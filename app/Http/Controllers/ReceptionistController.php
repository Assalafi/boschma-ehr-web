<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Encounter;
use App\Models\Patient;
use App\Models\Beneficiary;
use App\Models\Spouse;
use App\Models\Child;
use App\Models\Program;
use App\Models\EncounterAction;
use App\Enums\ActionType;
use App\Enums\EncounterStatus;
use Carbon\Carbon;

class ReceptionistController extends Controller
{
    protected function getFacilityId()
    {
        return Auth::user()->facility_id;
    }

    protected function hasReferralToFacility($patient, $facilityId)
    {
        if (!$patient) return false;
        return DB::table('service_referrals')
            ->join('encounters', 'service_referrals.encounter_id', '=', 'encounters.id')
            ->where('encounters.patient_id', $patient->id)
            ->where('service_referrals.to_facility_id', $facilityId)
            ->where('service_referrals.referral_type', 'patient')
            ->where('service_referrals.status', 'pending')
            ->where('service_referrals.approval_status', 'approved')
            ->whereNull('service_referrals.service_item_id')
            ->exists();
    }

    public function index()
    {
        return $this->dashboard();
    }

    public function dashboard()
    {
        $facilityId = $this->getFacilityId();
        $today = Carbon::today();
        
        // Today's statistics
        $todayEncounters = Encounter::where('facility_id', $facilityId)
            ->whereDate('created_at', $today)
            ->count();
            
        $pendingEncounters = Encounter::where('facility_id', $facilityId)
            ->where('status', Encounter::STATUS_REGISTERED)
            ->count();
        
        $awaitingTriage = Encounter::where('facility_id', $facilityId)
            ->where('status', Encounter::STATUS_REGISTERED)
            ->count();
            
        $completedToday = Encounter::where('facility_id', $facilityId)
            ->whereDate('created_at', $today)
            ->where('status', Encounter::STATUS_COMPLETED)
            ->count();
        
        // Weekly statistics
        $weekStart = Carbon::now()->startOfWeek();
        $weeklyEncounters = Encounter::where('facility_id', $facilityId)
            ->where('created_at', '>=', $weekStart)
            ->count();
        
        // Monthly statistics
        $monthStart = Carbon::now()->startOfMonth();
        $monthlyEncounters = Encounter::where('facility_id', $facilityId)
            ->where('created_at', '>=', $monthStart)
            ->count();
            
        // Referral patients awaiting processing (from service_referrals table)
        $pendingReferrals = DB::table('service_referrals')
            ->where('to_facility_id', $facilityId)
            ->where('status', 'pending')
            ->count();
            
        // Recent encounters (last 10)
        $recentEncounters = Encounter::with(['patient.beneficiary', 'program'])
            ->where('facility_id', $facilityId)
            ->latest()
            ->take(10)
            ->get();
        
        // Today's encounter queue
        $encounterQueue = Encounter::with(['patient.beneficiary', 'program'])
            ->where('facility_id', $facilityId)
            ->whereDate('created_at', $today)
            ->orderBy('created_at', 'desc')
            ->get();

        return view('receptionist.dashboard', compact(
            'todayEncounters',
            'pendingEncounters',
            'awaitingTriage',
            'completedToday',
            'weeklyEncounters',
            'monthlyEncounters',
            'pendingReferrals',
            'recentEncounters',
            'encounterQueue'
        ));
    }

    /**
     * Search for enrollees (beneficiaries, spouses, children) belonging to this facility
     */
    public function searchBeneficiary(Request $request)
    {
        $facilityId = $this->getFacilityId();
        $query = $request->get('q', $request->get('query', ''));
        
        $pendingReferrals = \App\Models\ServiceReferral::with([
                'encounter.patient.beneficiary',
                'encounter.patient.spouse.beneficiary',
                'encounter.patient.child.beneficiary',
                'fromFacility',
            ])
            ->where('to_facility_id', $facilityId)
            ->where('referral_type', 'patient')
            ->where('status', 'pending')
            ->where('approval_status', 'approved')
            ->whereNull('service_item_id')
            ->orderBy('created_at', 'desc')
            ->take(10)
            ->get()
            ->filter(fn ($referral) => $referral->encounter?->patient?->hasActivePrincipal());
        
        $enrollees = collect();
        
        if ($query && strlen($query) >= 2) {
            // Fetch active approved pending referrals directed to this facility
            $activeReferrals = DB::table('service_referrals')
                ->join('encounters', 'service_referrals.encounter_id', '=', 'encounters.id')
                ->join('patients', 'encounters.patient_id', '=', 'patients.id')
                ->leftJoin('facilities', 'service_referrals.from_facility_id', '=', 'facilities.id')
                ->where('service_referrals.to_facility_id', $facilityId)
                ->where('service_referrals.referral_type', 'patient')
                ->where('service_referrals.status', 'pending')
                ->where('service_referrals.approval_status', 'approved')
                ->whereNull('service_referrals.service_item_id')
                ->select(
                    'service_referrals.id as referral_id',
                    'service_referrals.reason as referral_reason',
                    'service_referrals.created_at as referral_date',
                    'facilities.name as from_facility_name',
                    'encounters.patient_id',
                    'patients.enrollee_number'
                )
                ->orderBy('service_referrals.created_at', 'desc')
                ->get();

            $eligibleReferralPatientIds = Patient::with([
                    'beneficiary',
                    'spouse.beneficiary',
                    'child.beneficiary',
                ])
                ->whereIn('id', $activeReferrals->pluck('patient_id')->filter()->unique())
                ->get()
                ->filter(fn ($patient) => $patient->hasActivePrincipal())
                ->modelKeys();

            $activeReferrals = $activeReferrals
                ->whereIn('patient_id', $eligibleReferralPatientIds)
                ->values();

            $referralsByPatientId = $activeReferrals->keyBy('patient_id');
            $referralsByEnrolleeNo = $activeReferrals->keyBy('enrollee_number');
            $referredPatientIds = $activeReferrals->pluck('patient_id')->filter()->unique();
            $referredEnrolleeNos = $activeReferrals->pluck('enrollee_number')->filter()->unique()->values();

            $getReferral = function($item) use ($referralsByPatientId, $referralsByEnrolleeNo) {
                if (!empty($item->patient) && $referralsByPatientId->has($item->patient->id)) {
                    return $referralsByPatientId->get($item->patient->id);
                }
                $boschma = $item->boschma_no ?? null;
                if ($boschma && $referralsByEnrolleeNo->has($boschma)) {
                    return $referralsByEnrolleeNo->get($boschma);
                }
                return null;
            };

            // Search beneficiaries
            $beneficiaries = Beneficiary::where('facility_id', $facilityId)
                ->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['active'])
                ->where(function($q) use ($query) {
                    $q->where('fullname', 'like', "%{$query}%")
                      ->orWhere('boschma_no', 'like', "%{$query}%")
                      ->orWhere('nin', 'like', "%{$query}%")
                      ->orWhere('phone_no', 'like', "%{$query}%");
                })
                ->with(['patient', 'program'])
                ->take(10)
                ->get()
                ->map(function($b) use ($getReferral) {
                    $ref = $getReferral($b);
                    return (object)[
                        'id' => $b->id, 'type' => 'beneficiary',
                        'name' => $b->fullname, 'boschma_no' => $b->boschma_no,
                        'gender' => $b->gender, 'dob' => $b->date_of_birth,
                        'nin' => $b->nin, 'phone' => $b->phone_no,
                        'photo' => $b->photo, 'status' => $ref ? 'Referred' : $b->status,
                        'program_name' => $b->program->name ?? 'N/A',
                        'facility_id' => $b->facility_id,
                        'program_id' => $b->program_id,
                        'patient' => $b->patient,
                        'original' => $b,
                        'is_referral' => $ref ? true : false,
                        'referral_id' => $ref->referral_id ?? null,
                        'from_facility_name' => $ref->from_facility_name ?? null,
                        'referral_reason' => $ref->referral_reason ?? null,
                        'referral_date' => $ref->referral_date ?? null,
                    ];
                });

            // Search spouses
            $spouses = Spouse::where('facility_id', $facilityId)
                ->whereHas('beneficiary', fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['active']))
                ->where(function($q) use ($query) {
                    $q->where('name', 'like', "%{$query}%")
                      ->orWhere('boschma_no', 'like', "%{$query}%")
                      ->orWhere('nin', 'like', "%{$query}%")
                      ->orWhere('phone', 'like', "%{$query}%");
                })
                ->with(['beneficiary.program', 'patient'])
                ->take(10)
                ->get()
                ->map(function($s) use ($getReferral) {
                    $ref = $getReferral($s);
                    return (object)[
                        'id' => $s->id, 'type' => 'spouse',
                        'name' => $s->name, 'boschma_no' => $s->boschma_no,
                        'gender' => $s->gender, 'dob' => $s->dob,
                        'nin' => $s->nin, 'phone' => $s->phone,
                        'photo' => $s->photo, 'status' => $ref ? 'Referred' : 'Active',
                        'program_name' => $s->beneficiary->program->name ?? 'N/A',
                        'facility_id' => $s->facility_id ?? $s->beneficiary->facility_id,
                        'program_id' => $s->beneficiary->program_id ?? null,
                        'patient' => $s->patient,
                        'original' => $s,
                        'is_referral' => $ref ? true : false,
                        'referral_id' => $ref->referral_id ?? null,
                        'from_facility_name' => $ref->from_facility_name ?? null,
                        'referral_reason' => $ref->referral_reason ?? null,
                        'referral_date' => $ref->referral_date ?? null,
                    ];
                });

            // Search children
            $children = Child::where('facility_id', $facilityId)
                ->whereHas('beneficiary', fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['active']))
                ->where(function($q) use ($query) {
                    $q->where('name', 'like', "%{$query}%")
                      ->orWhere('boschma_no', 'like', "%{$query}%")
                      ->orWhere('nin', 'like', "%{$query}%");
                })
                ->with(['beneficiary.program', 'patient'])
                ->take(10)
                ->get()
                ->map(function($c) use ($getReferral) {
                    $ref = $getReferral($c);
                    return (object)[
                        'id' => $c->id, 'type' => 'child',
                        'name' => $c->name, 'boschma_no' => $c->boschma_no,
                        'gender' => $c->gender, 'dob' => $c->dob,
                        'age' => $c->dob ? Carbon::parse($c->dob)->age : null,
                        'adult_dependent' => $c->dob ? Carbon::parse($c->dob)->age >= 18 : false,
                        'nin' => $c->nin, 'phone' => null,
                        'photo' => $c->photo, 'status' => $ref ? 'Referred' : 'Active',
                        'program_name' => $c->beneficiary->program->name ?? 'N/A',
                        'facility_id' => $c->facility_id ?? $c->beneficiary->facility_id,
                        'program_id' => $c->beneficiary->program_id ?? null,
                        'patient' => $c->patient,
                        'original' => $c,
                        'is_referral' => $ref ? true : false,
                        'referral_id' => $ref->referral_id ?? null,
                        'from_facility_name' => $ref->from_facility_name ?? null,
                        'referral_reason' => $ref->referral_reason ?? null,
                        'referral_date' => $ref->referral_date ?? null,
                    ];
                });

            // Search referred patients (from other facilities with pending referrals TO this facility)
            if ($referredEnrolleeNos->isNotEmpty()) {
                // Search beneficiaries from other facilities that have been referred here
                $referredBeneficiaries = Beneficiary::whereIn('boschma_no', $referredEnrolleeNos)
                    ->where('facility_id', '!=', $facilityId)
                    ->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['active'])
                    ->where(function($q) use ($query) {
                        $q->where('fullname', 'like', "%{$query}%")
                          ->orWhere('boschma_no', 'like', "%{$query}%")
                          ->orWhere('nin', 'like', "%{$query}%")
                          ->orWhere('phone_no', 'like', "%{$query}%");
                    })
                    ->with(['patient', 'program'])
                    ->take(10)
                    ->get()
                    ->map(function($b) use ($getReferral) {
                        $ref = $getReferral($b);
                        return (object)[
                            'id' => $b->id, 'type' => 'beneficiary',
                            'name' => $b->fullname, 'boschma_no' => $b->boschma_no,
                            'gender' => $b->gender, 'dob' => $b->date_of_birth,
                            'nin' => $b->nin, 'phone' => $b->phone_no,
                            'photo' => $b->photo, 'status' => 'Referred',
                            'program_name' => $b->program->name ?? 'N/A',
                            'facility_id' => $b->facility_id,
                            'program_id' => $b->program_id,
                            'patient' => $b->patient,
                            'original' => $b,
                            'is_referral' => true,
                            'referral_id' => $ref->referral_id ?? null,
                            'from_facility_name' => $ref->from_facility_name ?? null,
                            'referral_reason' => $ref->referral_reason ?? null,
                            'referral_date' => $ref->referral_date ?? null,
                        ];
                    });

                $beneficiaries = $beneficiaries->concat($referredBeneficiaries);

                // Search spouses from other facilities that have been referred here
                $referredSpouses = Spouse::whereIn('boschma_no', $referredEnrolleeNos)
                    ->where('facility_id', '!=', $facilityId)
                    ->whereHas('beneficiary', fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['active']))
                    ->where(function($q) use ($query) {
                        $q->where('name', 'like', "%{$query}%")
                          ->orWhere('boschma_no', 'like', "%{$query}%")
                          ->orWhere('nin', 'like', "%{$query}%")
                          ->orWhere('phone', 'like', "%{$query}%");
                    })
                    ->with(['beneficiary.program', 'patient'])
                    ->take(10)
                    ->get()
                    ->map(function($s) use ($getReferral) {
                        $ref = $getReferral($s);
                        return (object)[
                            'id' => $s->id, 'type' => 'spouse',
                            'name' => $s->name, 'boschma_no' => $s->boschma_no,
                            'gender' => $s->gender, 'dob' => $s->dob,
                            'nin' => $s->nin, 'phone' => $s->phone,
                            'photo' => $s->photo, 'status' => 'Referred',
                            'program_name' => $s->beneficiary->program->name ?? 'N/A',
                            'facility_id' => $s->facility_id ?? $s->beneficiary->facility_id,
                            'program_id' => $s->beneficiary->program_id ?? null,
                            'patient' => $s->patient,
                            'original' => $s,
                            'is_referral' => true,
                            'referral_id' => $ref->referral_id ?? null,
                            'from_facility_name' => $ref->from_facility_name ?? null,
                            'referral_reason' => $ref->referral_reason ?? null,
                            'referral_date' => $ref->referral_date ?? null,
                        ];
                    });

                $spouses = $spouses->concat($referredSpouses);

                // Search children from other facilities that have been referred here
                $referredChildren = Child::whereIn('boschma_no', $referredEnrolleeNos)
                    ->where('facility_id', '!=', $facilityId)
                    ->whereHas('beneficiary', fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['active']))
                    ->where(function($q) use ($query) {
                        $q->where('name', 'like', "%{$query}%")
                          ->orWhere('boschma_no', 'like', "%{$query}%")
                          ->orWhere('nin', 'like', "%{$query}%");
                    })
                    ->with(['beneficiary.program', 'patient'])
                    ->take(10)
                    ->get()
                    ->map(function($c) use ($getReferral) {
                        $ref = $getReferral($c);
                        return (object)[
                            'id' => $c->id, 'type' => 'child',
                            'name' => $c->name, 'boschma_no' => $c->boschma_no,
                            'gender' => $c->gender, 'dob' => $c->dob,
                            'age' => $c->dob ? Carbon::parse($c->dob)->age : null,
                            'adult_dependent' => $c->dob ? Carbon::parse($c->dob)->age >= 18 : false,
                            'nin' => $c->nin, 'phone' => null,
                            'photo' => $c->photo, 'status' => 'Referred',
                            'program_name' => $c->beneficiary->program->name ?? 'N/A',
                            'facility_id' => $c->facility_id ?? $c->beneficiary->facility_id,
                            'program_id' => $c->beneficiary->program_id ?? null,
                            'patient' => $c->patient,
                            'original' => $c,
                            'is_referral' => true,
                            'referral_id' => $ref->referral_id ?? null,
                            'from_facility_name' => $ref->from_facility_name ?? null,
                            'referral_reason' => $ref->referral_reason ?? null,
                            'referral_date' => $ref->referral_date ?? null,
                        ];
                    });

                $children = $children->concat($referredChildren);
            }

            $enrollees = $beneficiaries->concat($spouses)->concat($children)->unique(fn($item) => $item->type . '_' . $item->id)->take(20);
        }
        
        if ($request->ajax()) {
            return response()->json($enrollees);
        }
        
        // Keep variable name for backward compat with view
        $beneficiaries = $enrollees;
        return view('receptionist.beneficiaries.search', compact('beneficiaries', 'query', 'pendingReferrals'));
    }

    /**
     * Show beneficiary details for check-in
     */
    public function showBeneficiary(string $type, int $id)
    {
        $facilityId = $this->getFacilityId();
        
        // Resolve the correct model based on type
        switch ($type) {
            case 'spouse':
                $enrollee = Spouse::with(['beneficiary.program', 'patient'])->findOrFail($id);
                if ($enrollee->facility_id !== $facilityId && !$this->hasReferralToFacility($enrollee->patient, $facilityId)) abort(403);
                $beneficiary = (object)[
                    'id' => $enrollee->id, 'type' => 'spouse',
                    'fullname' => $enrollee->name, 'boschma_no' => $enrollee->boschma_no,
                    'gender' => $enrollee->gender, 'date_of_birth' => $enrollee->dob,
                    'phone_no' => $enrollee->phone, 'nin' => $enrollee->nin,
                    'photo' => $enrollee->photo,
                    'program' => $enrollee->beneficiary->program ?? null,
                    'program_id' => $enrollee->beneficiary->program_id ?? null,
                    'status' => 'Active', 'patient' => $enrollee->patient,
                    'spouse' => null, 'children' => collect(),
                ];
                break;
            case 'child':
                $enrollee = Child::with(['beneficiary.program', 'patient'])->findOrFail($id);
                if ($enrollee->facility_id !== $facilityId && !$this->hasReferralToFacility($enrollee->patient, $facilityId)) abort(403);
                $beneficiary = (object)[
                    'id' => $enrollee->id, 'type' => 'child',
                    'fullname' => $enrollee->name, 'boschma_no' => $enrollee->boschma_no,
                    'gender' => $enrollee->gender, 'date_of_birth' => $enrollee->dob,
                    'phone_no' => null, 'nin' => $enrollee->nin,
                    'photo' => $enrollee->photo,
                    'program' => $enrollee->beneficiary->program ?? null,
                    'program_id' => $enrollee->beneficiary->program_id ?? null,
                    'status' => 'Active', 'patient' => $enrollee->patient,
                    'spouse' => null, 'children' => collect(),
                ];
                break;
            default: // beneficiary
                $enrollee = Beneficiary::with(['patient', 'program', 'spouse', 'children'])->findOrFail($id);
                if ($enrollee->facility_id !== $facilityId && !$this->hasReferralToFacility($enrollee->patient, $facilityId)) abort(403);
                $beneficiary = (object)[
                    'id' => $enrollee->id, 'type' => 'beneficiary',
                    'fullname' => $enrollee->fullname, 'boschma_no' => $enrollee->boschma_no,
                    'gender' => $enrollee->gender, 'date_of_birth' => $enrollee->date_of_birth,
                    'phone_no' => $enrollee->phone_no, 'nin' => $enrollee->nin,
                    'photo' => $enrollee->photo,
                    'program' => $enrollee->program,
                    'program_id' => $enrollee->program_id,
                    'status' => $enrollee->status, 'patient' => $enrollee->patient,
                    'spouse' => $enrollee->spouse, 'children' => $enrollee->children ?? collect(),
                ];
        }
        
        // Get recent encounters and check for ongoing encounter
        $recentEncounters = [];
        $ongoingEncounter = null;
        $pendingReferral = null;
        
        if ($beneficiary->patient) {
            $recentEncounters = Encounter::where('patient_id', $beneficiary->patient->id)
                ->with(['facility', 'program'])
                ->latest()
                ->take(5)
                ->get();
            
            // Check for ongoing (not completed/cancelled) encounter
            $ongoingEncounter = Encounter::where('patient_id', $beneficiary->patient->id)
                ->whereNotIn('status', [Encounter::STATUS_COMPLETED, Encounter::STATUS_CANCELLED])
                ->with(['facility', 'program'])
                ->latest()
                ->first();

            // Check for pending approved referral to this facility
            $pendingReferral = \App\Models\ServiceReferral::whereHas('encounter', fn($q) => $q->where('patient_id', $beneficiary->patient->id))
                ->where('to_facility_id', $facilityId)
                ->where('referral_type', 'patient')
                ->where('status', 'pending')
                ->where('approval_status', 'approved')
                ->whereNull('service_item_id')
                ->with('fromFacility')
                ->latest()
                ->first();
        }
        
        $programs = Program::all();
        
        return view('receptionist.beneficiaries.show', compact('beneficiary', 'recentEncounters', 'ongoingEncounter', 'programs', 'pendingReferral'));
    }

    /**
     * Check-in a beneficiary and create an encounter
     */
    public function checkIn(Request $request, string $type, int $id)
    {
        $facilityId = $this->getFacilityId();
        
        // Resolve the correct model based on type
        switch ($type) {
            case 'spouse':
                $enrollee = Spouse::with(['beneficiary.program', 'patient'])->findOrFail($id);
                if ($enrollee->facility_id !== $facilityId && !$this->hasReferralToFacility($enrollee->patient, $facilityId)) abort(403);
                $fullname = $enrollee->name;
                $boschmaNo = $enrollee->boschma_no;
                $programId = $enrollee->beneficiary->program_id ?? null;
                $enrolleeType = 'spouse';
                break;
            case 'child':
                $enrollee = Child::with(['beneficiary.program', 'patient'])->findOrFail($id);
                if ($enrollee->facility_id !== $facilityId && !$this->hasReferralToFacility($enrollee->patient, $facilityId)) abort(403);
                $fullname = $enrollee->name;
                $boschmaNo = $enrollee->boschma_no;
                $programId = $enrollee->beneficiary->program_id ?? null;
                $enrolleeType = 'child';
                break;
            default: // beneficiary
                $enrollee = Beneficiary::with(['patient', 'program'])->findOrFail($id);
                if ($enrollee->facility_id !== $facilityId && !$this->hasReferralToFacility($enrollee->patient, $facilityId)) abort(403);
                $fullname = $enrollee->fullname;
                $boschmaNo = $enrollee->boschma_no;
                $programId = $enrollee->program_id;
                $enrolleeType = 'beneficiary';
        }
        
        $request->validate([
            'nature_of_visit' => 'required|string',
            'visit_date' => 'required|date',
            'chief_complaint' => 'nullable|string|max:500',
        ]);
        
        DB::beginTransaction();
        try {
            // Get or create patient record for this enrollee
            $patient = $enrollee->patient;
            $isNewPatient = false;
            
            if (!$patient) {
                $isNewPatient = true;
                
                // Generate unique file number
                do {
                    $fileNumber = 'PAT-' . date('Y') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
                } while (Patient::where('file_number', $fileNumber)->exists());
                
                $patient = Patient::create([
                    'file_number' => $fileNumber,
                    'enrollee_number' => $boschmaNo,
                    'enrollee_type' => $enrolleeType,
                ]);
                
                // Update enrollee with patient_id
                if ($type === 'beneficiary') {
                    $enrollee->update(['patient_id' => $patient->id]);
                }
            }
            
            // Check if this is a referred patient
            $isReferral = $enrollee->facility_id !== $facilityId;
            $referral = null;
            $referralReason = '';
            if ($isReferral && $patient) {
                $referral = DB::table('service_referrals')
                    ->join('encounters', 'service_referrals.encounter_id', '=', 'encounters.id')
                    ->join('facilities', 'service_referrals.from_facility_id', '=', 'facilities.id')
                    ->where('encounters.patient_id', $patient->id)
                    ->where('service_referrals.to_facility_id', $facilityId)
                    ->where('service_referrals.referral_type', 'patient')
                    ->where('service_referrals.status', 'pending')
                    ->where('service_referrals.approval_status', 'approved')
                    ->whereNull('service_referrals.service_item_id')
                    ->select('service_referrals.*', 'facilities.name as from_facility_name')
                    ->first();
                if ($referral) {
                    $referralReason = 'Referred from ' . ($referral->from_facility_name ?? 'another facility') . '. Reason: ' . Str::limit($referral->reason, 200);
                }
            }

            // Create encounter
            $encounter = Encounter::create([
                'patient_id' => $patient->id,
                'facility_id' => $facilityId,
                'program_id' => $programId,
                'nature_of_visit' => $request->nature_of_visit,
                'mode_of_entry' => $isReferral ? 'Referral' : 'Walk-in',
                'reason_for_visit' => $isReferral && $referralReason ? $referralReason : $request->chief_complaint,
                'status' => Encounter::STATUS_REGISTERED,
                'officer_in_charge_id' => Auth::id(),
                'visit_date' => $request->visit_date ?? now(),
            ]);

            // Update referral status to accepted
            if ($referral) {
                DB::table('service_referrals')->where('id', $referral->id)->update(['status' => 'accepted', 'updated_at' => now()]);
            }
            
            // Log the registration action
            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id' => Auth::id(),
                'action_type' => ActionType::REGISTRATION,
                'description' => $isReferral
                    ? 'Referred patient registered from ' . ($referral->from_facility_name ?? 'another facility') . ' by ' . Auth::user()->name
                    : 'Patient checked in by ' . Auth::user()->name,
                'action_time' => now(),
            ]);
            
            DB::commit();
            
            $successMessage = $fullname . ' checked in successfully.';
            if ($isNewPatient) {
                $successMessage .= ' New patient file ' . $patient->file_number . ' created.';
            }
            
            return redirect()->route('receptionist.encounters.show', $encounter)
                ->with('success', $successMessage);
                
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to check in patient: ' . $e->getMessage());
        }
    }

    /**
     * List all encounters for today
     */
    public function encounters(Request $request)
    {
        $facilityId = $this->getFacilityId();
        $date = $request->get('date', today()->format('Y-m-d'));
        $status = $request->get('status');
        
        $query = Encounter::with(['patient', 'program', 'officerInCharge'])
            ->where('facility_id', $facilityId)
            ->whereDate('created_at', $date);
        
        if ($status) {
            $query->where('status', $status);
        }
        
        $encounters = $query->orderBy('created_at', 'desc')->paginate(20);
        
        $statuses = [
            Encounter::STATUS_REGISTERED,
            Encounter::STATUS_TRIAGED,
            Encounter::STATUS_IN_CONSULTATION,
            Encounter::STATUS_AWAITING_LAB,
            Encounter::STATUS_AWAITING_PHARMACY,
            Encounter::STATUS_FOLLOW_UP,
            Encounter::STATUS_ADMITTED,
            Encounter::STATUS_COMPLETED,
            Encounter::STATUS_CANCELLED,
        ];
        
        return view('receptionist.encounters.index', compact('encounters', 'date', 'status', 'statuses'));
    }

    /**
     * Show single encounter details
     */
    public function showEncounter(Encounter $encounter)
    {
        $facilityId = $this->getFacilityId();
        
        if ($encounter->facility_id !== $facilityId) {
            abort(403, 'This encounter does not belong to your facility.');
        }
        
        $encounter->load([
            'patient',
            'program',
            'facility',
            'officerInCharge',
            'vitalSigns',
            'actions.user',
        ]);
        
        return view('receptionist.encounters.show', compact('encounter'));
    }

    /**
     * Forward encounter to nurse (triage stage)
     */
    public function forwardToNurse(Request $request, Encounter $encounter)
    {
        $facilityId = $this->getFacilityId();
        
        if ($encounter->facility_id !== $facilityId) {
            abort(403, 'This encounter does not belong to your facility.');
        }
        
        if ($encounter->status !== Encounter::STATUS_REGISTERED) {
            return back()->with('error', 'Only registered encounters can be forwarded to nurse.');
        }
        
        $encounter->update([
            'status' => Encounter::STATUS_REGISTERED,
        ]);
        
        EncounterAction::create([
            'encounter_id' => $encounter->id,
            'user_id' => Auth::id(),
            'action_type' => ActionType::REGISTRATION,
            'description' => 'Encounter forwarded to triage by ' . Auth::user()->name,
            'action_time' => now(),
        ]);
        
        return redirect()->route('receptionist.encounters.index')
            ->with('success', 'Patient forwarded to nurse for triage.');
    }

    /**
     * Send any active encounter back to nurse for re-triage
     */
    public function sendToTriage(Request $request, Encounter $encounter)
    {
        $facilityId = $this->getFacilityId();
        
        if ($encounter->facility_id !== $facilityId) {
            abort(403, 'This encounter does not belong to your facility.');
        }
        
        $blockedStatuses = [Encounter::STATUS_COMPLETED, Encounter::STATUS_CANCELLED];
        if (in_array($encounter->status, $blockedStatuses)) {
            return back()->with('error', 'Completed or cancelled encounters cannot be sent for triage.');
        }
        
        $previousStatus = $encounter->status;
        $encounter->update([
            'status' => Encounter::STATUS_REGISTERED,
        ]);
        
        EncounterAction::create([
            'encounter_id' => $encounter->id,
            'user_id' => Auth::id(),
            'action_type' => ActionType::TRIAGE,
            'description' => 'Encounter sent back for re-triage by ' . Auth::user()->name . ' (was: ' . $previousStatus . ')',
            'action_time' => now(),
        ]);
        
        return redirect()->route('receptionist.encounters.show', $encounter)
            ->with('success', 'Patient sent to nurse for re-triage.');
    }

    /**
     * Reopen a Follow-up encounter so it can continue through triage → queue → consultation
     */
    public function reopenFollowUp(Request $request, Encounter $encounter)
    {
        $facilityId = $this->getFacilityId();
        
        if ($encounter->facility_id !== $facilityId) {
            abort(403, 'This encounter does not belong to your facility.');
        }
        
        if ($encounter->status !== Encounter::STATUS_FOLLOW_UP) {
            return back()->with('error', 'Only follow-up encounters can be reopened.');
        }
        
        $encounter->update([
            'status' => Encounter::STATUS_REGISTERED,
        ]);
        
        EncounterAction::create([
            'encounter_id' => $encounter->id,
            'user_id' => Auth::id(),
            'action_type' => ActionType::REGISTRATION,
            'description' => 'Follow-up encounter reopened and sent for triage by ' . Auth::user()->name,
            'action_time' => now(),
        ]);
        
        return redirect()->route('receptionist.encounters.show', $encounter)
            ->with('success', 'Follow-up encounter reopened. Patient has been sent for triage.');
    }

    /**
     * Patient/Encounter history
     */
    public function history(Request $request)
    {
        $facilityId = $this->getFacilityId();
        $search = $request->get('search');
        $dateFrom = $request->get('date_from');
        $dateTo = $request->get('date_to');
        
        $query = Encounter::with(['patient', 'program'])
            ->where('facility_id', $facilityId);
        
        if ($search) {
            $query->whereHas('patient', function($q) use ($search) {
                $q->search($search);
            });
        }
        
        if ($dateFrom) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        
        if ($dateTo) {
            $query->whereDate('created_at', '<=', $dateTo);
        }
        
        $encounters = $query->orderBy('created_at', 'desc')->paginate(20);
        
        return view('receptionist.history.index', compact('encounters', 'search', 'dateFrom', 'dateTo'));
    }

    /**
     * Referrals management — shows referrals sent TO this facility from service_referrals table
     */
    public function referrals(Request $request)
    {
        $facilityId = $this->getFacilityId();
        $status = $request->get('status', 'pending');
        
        $query = \App\Models\ServiceReferral::with([
                'encounter.patient.beneficiary',
                'encounter.patient.spouse.beneficiary',
                'encounter.patient.child.beneficiary',
                'encounter.program',
                'fromFacility',
                'toFacility',
                'rejectedByUser',
            ])
            ->where('referral_type', 'patient')
            ->whereNull('service_item_id');
        
        if ($status === 'outgoing') {
            $query->where('from_facility_id', $facilityId);
        } elseif ($status === 'rejected') {
            $query->where('to_facility_id', $facilityId)
                ->where(function ($q) {
                    $q->where('status', 'rejected')
                      ->orWhere('approval_status', 'rejected');
                });
        } else {
            $query->where('to_facility_id', $facilityId);
            if ($status === 'pending') {
                $query->where('status', 'pending')->where('approval_status', 'approved');
            } elseif ($status === 'processed') {
                $query->where(function ($q) {
                    $q->where('status', '!=', 'pending')
                      ->orWhere('approval_status', 'rejected');
                });
            } else {
                $query->where(function ($q) {
                    $q->where('approval_status', 'approved')
                      ->orWhere('status', '!=', 'pending')
                      ->orWhere('approval_status', 'rejected');
                });
            }
        }
        
        if ($request->filled('program')) {
            $query->whereHas('encounter', function($q) use ($request) {
                $q->where('program_id', $request->program);
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('encounter.patient', function($q) use ($search) {
                $q->search($search);
            });
        }
        
        $referrals = $query->orderBy('created_at', 'desc')->paginate(20);
        $programs = \App\Models\Program::orderBy('name')->get();
        $search = $request->get('search');
        $program_id = $request->get('program');
        
        return view('receptionist.referrals.index', compact('referrals', 'status', 'programs', 'search', 'program_id'));
    }

    /**
     * Register a referred patient — creates a new encounter at this facility
     */
    public function registerReferral(Request $request, \App\Models\ServiceReferral $referral)
    {
        $facilityId = $this->getFacilityId();
        
        if ((int) $referral->to_facility_id !== (int) $facilityId) {
            abort(403, 'This referral is not for your facility.');
        }
        
        if ($referral->status !== 'pending') {
            return back()->with('error', 'This referral has already been processed.');
        }

        if ($referral->approval_status !== 'approved') {
            return back()->with('error', 'This referral is not yet approved by the admin.');
        }
        
        $originalEncounter = Encounter::find($referral->encounter_id);
        if (!$originalEncounter) {
            return back()->with('error', 'Original encounter not found.');
        }
        
        DB::beginTransaction();
        try {
            // Create new encounter at this facility
            $encounter = Encounter::create([
                'patient_id'           => $originalEncounter->patient_id,
                'facility_id'          => $facilityId,
                'program_id'           => $originalEncounter->program_id,
                'nature_of_visit'      => $originalEncounter->nature_of_visit ?? 'Referral',
                'mode_of_entry'        => 'Referral',
                'reason_for_visit'     => 'Referred from ' . ($referral->fromFacility->name ?? 'another facility') . '. Reason: ' . Str::limit($referral->reason, 200),
                'status'               => Encounter::STATUS_REGISTERED,
                'officer_in_charge_id' => Auth::id(),
                'visit_date'           => now(),
            ]);
            
            // Update referral status to accepted
            $referral->update(['status' => 'accepted']);
            
            // Log the registration action
            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => Auth::id(),
                'action_type'  => ActionType::REGISTRATION,
                'description'  => 'Referred patient registered from ' . ($referral->fromFacility->name ?? 'another facility') . ' by ' . Auth::user()->name,
                'action_time'  => now(),
            ]);
            
            DB::commit();
            
            return redirect()->route('receptionist.encounters.show', $encounter)
                ->with('success', 'Referred patient registered successfully. You can now forward to nurse for triage.');
                
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to register referred patient: ' . $e->getMessage());
        }
    }

    /**
     * Reject a referred patient
     */
    public function rejectReferral(Request $request, \App\Models\ServiceReferral $referral)
    {
        $facilityId = $this->getFacilityId();
        
        if ((int) $referral->to_facility_id !== (int) $facilityId) {
            abort(403, 'This referral is not for your facility.');
        }
        
        if ($referral->status !== 'pending') {
            return back()->with('error', 'This referral has already been processed.');
        }

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:1000',
        ]);
        
        DB::beginTransaction();
        try {
            $referral->update([
                'status'           => 'rejected',
                'approval_status'  => 'rejected',
                'rejection_reason' => $validated['rejection_reason'],
                'rejected_by'      => Auth::id(),
                'rejected_at'      => now(),
            ]);

            if ($referral->encounter_id) {
                EncounterAction::create([
                    'encounter_id' => $referral->encounter_id,
                    'user_id'      => Auth::id(),
                    'action_type'  => ActionType::REGISTRATION,
                    'description'  => 'Referral rejected by ' . Auth::user()->name . '. Reason: ' . Str::limit($validated['rejection_reason'], 150),
                    'action_time'  => now(),
                ]);
            }

            DB::commit();

            return back()->with('success', 'Referral has been rejected successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to reject referral: ' . $e->getMessage());
        }
    }

    /**
     * Reports overview
     */
    public function reports(Request $request)
    {
        $facilityId = $this->getFacilityId();
        $period = $request->get('period', 'today');
        
        $dateFrom = match($period) {
            'today' => today(),
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            'year' => now()->startOfYear(),
            default => today(),
        };
        
        // Encounter statistics
        $totalEncounters = Encounter::where('facility_id', $facilityId)
            ->where('created_at', '>=', $dateFrom)
            ->count();
        
        $encountersByStatus = Encounter::where('facility_id', $facilityId)
            ->where('created_at', '>=', $dateFrom)
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->get()
            ->pluck('count', 'status');
        
        $encountersByNature = Encounter::where('facility_id', $facilityId)
            ->where('created_at', '>=', $dateFrom)
            ->select('nature_of_visit', DB::raw('count(*) as count'))
            ->groupBy('nature_of_visit')
            ->get()
            ->pluck('count', 'nature_of_visit');
        
        $encountersByEntry = Encounter::where('facility_id', $facilityId)
            ->where('created_at', '>=', $dateFrom)
            ->select('mode_of_entry', DB::raw('count(*) as count'))
            ->groupBy('mode_of_entry')
            ->get()
            ->pluck('count', 'mode_of_entry');
        
        // Daily breakdown for charts
        $dailyEncounters = Encounter::where('facility_id', $facilityId)
            ->where('created_at', '>=', $dateFrom)
            ->select(DB::raw('DATE(created_at) as date'), DB::raw('count(*) as count'))
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get();
        
        return view('receptionist.reports.index', compact(
            'period',
            'totalEncounters',
            'encountersByStatus',
            'encountersByNature',
            'encountersByEntry',
            'dailyEncounters'
        ));
    }

    /**
     * Cancel an encounter
     */
    public function cancelEncounter(Request $request, Encounter $encounter)
    {
        $facilityId = $this->getFacilityId();
        
        if ($encounter->facility_id !== $facilityId) {
            abort(403, 'This encounter does not belong to your facility.');
        }
        
        $request->validate([
            'cancellation_reason' => 'required|string|max:500',
        ]);
        
        $encounter->update([
            'status' => Encounter::STATUS_CANCELLED,
            'cancellation_reason' => $request->cancellation_reason,
        ]);
        
        EncounterAction::create([
            'encounter_id' => $encounter->id,
            'user_id' => Auth::id(),
            'action_type' => ActionType::REGISTRATION,
            'description' => 'Encounter cancelled: ' . $request->cancellation_reason,
            'action_time' => now(),
        ]);
        
        return redirect()->route('receptionist.encounters.index')
            ->with('success', 'Encounter cancelled successfully.');
    }
}
