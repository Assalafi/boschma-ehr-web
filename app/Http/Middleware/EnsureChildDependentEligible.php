<?php

namespace App\Http\Middleware;

use App\Models\Admission;
use App\Models\Beneficiary;
use App\Models\Child;
use App\Models\ClinicalConsultation;
use App\Models\Encounter;
use App\Models\Investigation;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\ServiceOrderItem;
use App\Models\ServiceOrder;
use App\Models\ServiceReferral;
use App\Models\Spouse;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureChildDependentEligible
{
    private const MESSAGE = 'This child dependant has reached age 18 and is no longer eligible for dependant services.';

    public function handle(Request $request, Closure $next): Response
    {
        $routeName = (string) ($request->route()?->getName() ?? '');
        if (!$this->isServiceRoute($routeName)) {
            return $next($request);
        }

        $patient = $this->resolvePatient($request);
        if ($this->isAdultChildRoute($request) || $patient?->isAdultChildDependent()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => self::MESSAGE], 403);
            }

            abort(403, self::MESSAGE);
        }

        if ($this->isInactiveEnrolleeRoute($request) || ($patient && !$patient->hasActivePrincipal())) {
            abort(403, 'Only active beneficiaries and their eligible dependants can receive services.');
        }

        if ($request->routeIs('patients.store')) {
            $beneficiary = Beneficiary::find($request->input('beneficiary_id'));
            if (!$beneficiary || strtolower(trim((string) $beneficiary->status)) !== 'active') {
                abort(403, 'Only active beneficiaries can be registered for services.');
            }
        }

        return $next($request);
    }

    private function isAdultChildRoute(Request $request): bool
    {
        if ($request->route('type') !== 'child' || !$request->route('id')) {
            return false;
        }

        $child = $request->route('id') instanceof Child
            ? $request->route('id')
            : Child::find($request->route('id'));

        return $child?->dob ? Carbon::parse($child->dob)->age >= 18 : false;
    }

    private function isInactiveEnrolleeRoute(Request $request): bool
    {
        if (!in_array($request->route()?->getName(), [
            'receptionist.beneficiaries.show',
            'receptionist.beneficiaries.checkin',
        ], true)) {
            return false;
        }

        $type = $request->route('type');
        $id = $request->route('id');

        if ($type === 'beneficiary') {
            $principal = Beneficiary::find($id);
        } elseif ($type === 'spouse') {
            $principal = Spouse::with('beneficiary')->find($id)?->beneficiary;
        } elseif ($type === 'child') {
            $principal = Child::with('beneficiary')->find($id)?->beneficiary;
        } else {
            return true;
        }

        return !$principal || strtolower(trim((string) $principal->status)) !== 'active';
    }

    private function isServiceRoute(string $name): bool
    {
        foreach ([
            'receptionist.beneficiaries.show', 'receptionist.beneficiaries.checkin',
            'receptionist.encounters.', 'receptionist.referrals.register',
            'patients.show', 'patients.edit', 'patients.update',
            'patients.store',
            'patient.dashboard', 'patient.history', 'queue.',
            'triage.', 'drug-administration.', 'admitted.',
            'nurse.triage.', 'nurse.drug-administration.', 'nurse.admitted.',
            'consultation.', 'consultations.', 'prescriptions.', 'investigations.',
            'doctor.consultation.', 'doctor.queue.', 'doctor.patient.dashboard', 'doctor.patient.history', 'doctor.lab-results.',
            'pharmacy.', 'dispensation.', 'lab-orders.', 'lab-results.', 'radiology.',
            'radiologist.order.', 'laboratory.order.',
        ] as $prefix) {
            if ($name === $prefix || str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function resolvePatient(Request $request): ?Patient
    {
        $route = $request->route();
        if (!$route) {
            return null;
        }

        $type = $route->parameter('type');
        $id = $route->parameter('id');
        if ($type === 'child' && $id !== null) {
            $child = $id instanceof Child ? $id : Child::with('patient')->find($id);
            return $child?->patient;
        }

        if (in_array($route->getName(), ['lab-results.create', 'lab-results.store'], true)) {
            return ServiceOrderItem::with('serviceOrder.encounter.patient')
                ->find($route->parameter('order'))?->serviceOrder?->encounter?->patient;
        }

        foreach (['patient', 'encounter', 'consultation', 'prescription', 'prescriptionItem', 'investigation', 'item', 'order', 'referral', 'admission'] as $key) {
            $model = $route->parameter($key);
            if (!$model) {
                continue;
            }

            $patient = $this->patientFromModel($key, $model);
            if ($patient) {
                return $patient;
            }
        }

        $encounterId = $request->input('encounter_id');
        if ($encounterId) {
            return Encounter::with('patient')->find($encounterId)?->patient;
        }

        $patientId = $request->input('patient_id');
        return $patientId ? Patient::find($patientId) : null;
    }

    private function patientFromModel(string $key, mixed $model): ?Patient
    {
        $class = match ($key) {
            'patient' => Patient::class,
            'encounter' => Encounter::class,
            'consultation' => ClinicalConsultation::class,
            'prescription' => Prescription::class,
            'prescriptionItem' => PrescriptionItem::class,
            'investigation' => Investigation::class,
            'item' => $model instanceof PrescriptionItem ? PrescriptionItem::class : ServiceOrderItem::class,
            'order' => $model instanceof ServiceOrderItem ? ServiceOrderItem::class : ServiceOrder::class,
            'referral' => ServiceReferral::class,
            'admission' => Admission::class,
            default => null,
        };

        if (!$class) {
            return null;
        }

        $record = $model instanceof $class ? $model : $class::find($model);
        if (!$record) {
            return null;
        }

        return match ($key) {
            'patient' => $record,
            'encounter', 'admission' => $record->patient ?? $record->encounter?->patient,
            'consultation' => $record->encounter?->patient,
            'prescription' => $record->clinicalConsultation?->encounter?->patient,
            'prescriptionItem' => $record->prescription?->clinicalConsultation?->encounter?->patient,
            'investigation' => $record->patient ?? $record->encounter?->patient ?? $record->consultation?->encounter?->patient,
            'item' => $record instanceof PrescriptionItem
                ? $record->prescription?->clinicalConsultation?->encounter?->patient
                : $record->serviceOrder?->encounter?->patient,
            'order' => $record instanceof ServiceOrderItem
                ? $record->serviceOrder?->encounter?->patient
                : $record->encounter?->patient,
            'referral' => $record->encounter?->patient,
            default => null,
        };
    }
}
