<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Encounter;
use App\Models\ClinicalConsultation;
use App\Models\ClinicalDiagnosis;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Investigation;
use App\Models\Drug;
use App\Models\IcdCode;
use App\Models\EncounterAction;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\ServiceReferral;
use App\Models\ServiceItem;
use App\Models\ServiceCategory;
use App\Models\Facility;
use App\Models\Patient;
use App\Models\Ward;
use App\Models\Room;
use App\Models\Bed;
use App\Models\Admission;
use App\Enums\ActionType;

class DoctorController extends Controller
{
    public function index()
    {
        return $this->dashboard();
    }

    public function dashboard()
    {
        $user = Auth::user();
        $facilityId = $user->facility_id;
        
        // Patients waiting for consultation (triaged but no consultation yet)
        $pendingConsultations = Encounter::where('facility_id', $facilityId)
            ->where('status', Encounter::STATUS_TRIAGED)
            ->whereDoesntHave('consultations')
            ->count();
        
        // In-progress consultations (started but not completed)
        $inProgressCount = ClinicalConsultation::whereHas('encounter', function($q) use ($facilityId) {
                $q->where('facility_id', $facilityId)
                  ->where('status', '!=', Encounter::STATUS_CANCELLED);
            })
            ->where('status', ClinicalConsultation::STATUS_IN_PROGRESS)
            ->count();
            
        // Completed consultations today
        $completedToday = ClinicalConsultation::whereHas('encounter', function($q) use ($facilityId) {
                $q->where('facility_id', $facilityId);
            })
            ->where('status', ClinicalConsultation::STATUS_COMPLETED)
            ->whereDate('created_at', today())
            ->count();
        
        // My consultations today
        $myConsultationsToday = ClinicalConsultation::where('doctor_id', $user->id)
            ->whereDate('created_at', today())
            ->count();
        
        // Pending investigation results
        $pendingInvestigations = Investigation::whereHas('consultation.encounter', function($q) use ($facilityId) {
                $q->where('facility_id', $facilityId);
            })
            ->where('status', 'Pending')
            ->count();

        // Patient queue - sorted by priority (Red first, then Yellow, then Green)
        $patientQueue = Encounter::with(['patient', 'vitalSigns', 'program'])
            ->where('facility_id', $facilityId)
            ->where('status', Encounter::STATUS_TRIAGED)
            ->whereDoesntHave('consultations')
            ->get()
            ->sortBy(function($encounter) {
                $priority = $encounter->vitalSigns->first()?->overall_priority ?? 'Green';
                return match($priority) {
                    'Red' => 1,
                    'Yellow' => 2,
                    'Green' => 3,
                    default => 4
                };
            })
            ->take(15);
            
        // Recent consultations
        $recentConsultations = ClinicalConsultation::with(['encounter.patient', 'doctor', 'diagnoses'])
            ->whereHas('encounter', function($q) use ($facilityId) {
                $q->where('facility_id', $facilityId);
            })
            ->latest()
            ->take(10)
            ->get();
            
        // Priority distribution today
        $priorityStats = Encounter::where('facility_id', $facilityId)
            ->whereHas('vitalSigns')
            ->whereDate('created_at', today())
            ->with('vitalSigns')
            ->get()
            ->groupBy(function($encounter) {
                return $encounter->vitalSigns->first()?->overall_priority ?? 'Unknown';
            })
            ->map->count()
            ->toArray();

        return view('doctor.dashboard', compact(
            'pendingConsultations',
            'inProgressCount',
            'completedToday',
            'myConsultationsToday',
            'pendingInvestigations',
            'patientQueue',
            'recentConsultations',
            'priorityStats'
        ));
    }

    /**
     * Patient Queue - Data-driven stages, not reliant on encounter status field.
     *  1. Awaiting Consultation = Triaged with no consultation
     *  2. In Consultation       = has an in-progress consultation
     *  3. Awaiting Lab          = has at least one pending service_order
     *  4. Awaiting Pharmacy     = has at least one pending/partial prescription
     *  5. Completed Today       = consultation completed today
     */
    public function queue(Request $request)
    {
        $user       = Auth::user();
        $facilityId = $user->facility_id;

        // Get doctor's assigned wards
        $doctorWardIds = $user->doctorWards()->pluck('wards.id')->toArray();

        $base = Encounter::where('facility_id', $facilityId);

        $counts = [
            'triaged'          => (clone $base)->whereIn('status', [Encounter::STATUS_TRIAGED, Encounter::STATUS_REGISTERED, Encounter::STATUS_WAITING])->where('status', '!=', Encounter::STATUS_COMPLETED)->whereDoesntHave('consultations', fn($q) => $q->whereNotIn('status', [ClinicalConsultation::STATUS_COMPLETED]))->whereHas('vitalSigns')->distinct('patient_id')->count('patient_id'),
            'inConsultation'   => (clone $base)->whereNotIn('status', [Encounter::STATUS_COMPLETED, Encounter::STATUS_CANCELLED, Encounter::STATUS_ADMITTED])->whereHas('consultations', fn($q) => $q->whereNotIn('status', [ClinicalConsultation::STATUS_COMPLETED]))->distinct('patient_id')->count('patient_id'),
            'awaitingLab'      => (clone $base)->whereNotIn('status', [Encounter::STATUS_COMPLETED, Encounter::STATUS_CANCELLED])->whereHas('serviceOrders', fn($q) => $q->where('status', 'pending'))->distinct('patient_id')->count('patient_id'),
            'awaitingPharmacy' => (clone $base)->whereNotIn('status', [Encounter::STATUS_COMPLETED, Encounter::STATUS_CANCELLED])->whereHas('consultations.prescriptions', fn($q) => $q->whereIn('status', [Prescription::STATUS_PENDING, Prescription::STATUS_PARTIAL]))->distinct('patient_id')->count('patient_id'),
            'admitted'         => (clone $base)->where('status', Encounter::STATUS_ADMITTED)
                                ->where(function($q) use ($user, $doctorWardIds) {
                                    // Patients admitted by this doctor
                                    $q->whereHas('admission', function($subQ) use ($user) {
                                        $subQ->where('admitted_by', $user->id);
                                    })
                                    // OR patients in doctor's assigned wards
                                    ->orWhere(function($subQ) use ($doctorWardIds) {
                                        if (!empty($doctorWardIds)) {
                                            $subQ->whereHas('admission', function($wardQ) use ($doctorWardIds) {
                                                $wardQ->whereIn('ward_id', $doctorWardIds);
                                            });
                                        }
                                    });
                                })
                                ->distinct('patient_id')->count('patient_id'),
            'referred'         => (clone $base)->where('status', Encounter::STATUS_REFERRED)
                                    ->whereDoesntHave('serviceReferrals', function($q) {
                                        $q->where('referral_type', 'patient')
                                          ->where(function($sq) {
                                              $sq->where('status', 'rejected')->orWhere('approval_status', 'rejected');
                                          });
                                    })
                                    ->distinct('patient_id')->count('patient_id'),
            'rejected'         => (clone $base)->where('status', '!=', Encounter::STATUS_CANCELLED)
                                ->where(function($q) {
                                    $q->whereHas('serviceReferrals', function($sq) {
                                        $sq->where('referral_type', 'patient')
                                           ->where(function($ssq) {
                                               $ssq->where('status', 'rejected')
                                                   ->orWhere('approval_status', 'rejected');
                                           });
                                    })
                                    ->orWhere('status', 'rejected')
                                    ->orWhere('outcome', 'Rejected');
                                })->distinct('patient_id')->count('patient_id'),
            'followUp'         => (clone $base)->where('status', Encounter::STATUS_FOLLOW_UP)->distinct('patient_id')->count('patient_id'),
            'completedToday'   => (clone $base)->whereNotIn('status', [Encounter::STATUS_REFERRED, Encounter::STATUS_FOLLOW_UP, Encounter::STATUS_ADMITTED, Encounter::STATUS_CANCELLED])->whereHas('consultations', fn($q) => $q->where('status', ClinicalConsultation::STATUS_COMPLETED)->whereDate('updated_at', today()))->distinct('patient_id')->count('patient_id'),
            'noShow'           => (clone $base)->where('status', Encounter::STATUS_CANCELLED)->where('outcome', 'No Show')->distinct('patient_id')->count('patient_id'),
        ];

        $programs = \App\Models\Program::orderBy('name')->pluck('name', 'id');
        $doctors  = \App\Models\User::where('facility_id', $facilityId)
            ->whereHas('roles', fn($q) => $q->where('name', 'Doctor'))
            ->orderBy('name')->pluck('name', 'id');
        $wards    = \App\Models\Ward::where('facility_id', $facilityId)->orderBy('name')->pluck('name', 'id');

        return view('doctor.queue', compact('counts', 'programs', 'doctors', 'wards'));
    }
    /**
     * AJAX - returns paginated, filtered HTML for one queue tab, grouped by patient.
     */
    public function queueTab(Request $request)
    {
        $user = Auth::user();
        $facilityId = $user->facility_id;
        $tab = $request->get('tab', 'triaged');
        $perPage = min(max((int) $request->get('per_page', 15), 1), 100);
        $page = max((int) $request->get('page', 1), 1);
        $search = trim($request->get('search', ''));

        // Get doctor's assigned wards
        $doctorWardIds = $user->doctorWards()->pluck('wards.id')->toArray();

        $query = Encounter::where('facility_id', $facilityId);
        if ($search) {
            $query->whereHas('patient', fn($q) => $q->search($search));
        }

        switch ($tab) {
            case 'triaged':
                $query->whereIn('status', [Encounter::STATUS_TRIAGED, Encounter::STATUS_REGISTERED, Encounter::STATUS_WAITING])
                    ->where('status', '!=', Encounter::STATUS_COMPLETED)
                    ->whereDoesntHave('consultations', fn($q) => $q->whereNotIn('status', [ClinicalConsultation::STATUS_COMPLETED]))
                    ->whereHas('vitalSigns');
                if ($request->filled('priority')) $query->whereHas('vitalSigns', fn($q) => $q->where('overall_priority', $request->priority));
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._triaged_table';
                break;
            case 'inConsultation':
                $query->whereNotIn('status', [Encounter::STATUS_COMPLETED, Encounter::STATUS_CANCELLED, Encounter::STATUS_ADMITTED])
                    ->whereHas('consultations', fn($q) => $q->whereNotIn('status', [ClinicalConsultation::STATUS_COMPLETED]));
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._consultation_table';
                break;
            case 'awaitingLab':
                $query->whereNotIn('status', [Encounter::STATUS_COMPLETED, Encounter::STATUS_CANCELLED])
                    ->whereHas('serviceOrders.items');
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._lab_table';
                break;
            case 'awaitingPharmacy':
                $query->whereNotIn('status', [Encounter::STATUS_COMPLETED, Encounter::STATUS_CANCELLED])
                    ->whereHas('consultations.prescriptions');
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._pharmacy_table';
                break;
            case 'admitted':
                $query->where('status', Encounter::STATUS_ADMITTED);
                if ($request->filled('program')) $query->where('program_id', $request->program);
                if ($request->filled('ward')) $query->whereHas('admission', fn($q) => $q->where('ward_id', $request->ward));

                // Filter admitted patients: doctor can see patients they admitted OR patients in their assigned wards
                $query->where(function($q) use ($user, $doctorWardIds) {
                    // Patients admitted by this doctor
                    $q->whereHas('admission', function($subQ) use ($user) {
                        $subQ->where('admitted_by', $user->id);
                    })
                    // OR patients in doctor's assigned wards
                    ->orWhere(function($subQ) use ($doctorWardIds) {
                        if (!empty($doctorWardIds)) {
                            $subQ->whereHas('admission', function($wardQ) use ($doctorWardIds) {
                                $wardQ->whereIn('ward_id', $doctorWardIds);
                            });
                        }
                    });
                });

                $partial = 'doctor.queue._admitted_table';
                break;
            case 'referred':
                $query->where('status', Encounter::STATUS_REFERRED)
                    ->whereDoesntHave('serviceReferrals', function($q) {
                        $q->where('referral_type', 'patient')
                          ->where(function($sq) {
                              $sq->where('status', 'rejected')->orWhere('approval_status', 'rejected');
                          });
                    });
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._referred_table';
                break;
            case 'rejected':
                $query->where('status', '!=', Encounter::STATUS_CANCELLED)
                    ->where(function($q) {
                        $q->whereHas('serviceReferrals', function($sq) {
                            $sq->where('referral_type', 'patient')
                               ->where(function($ssq) {
                                   $ssq->where('status', 'rejected')
                                       ->orWhere('approval_status', 'rejected');
                               });
                        })
                        ->orWhere('status', 'rejected')
                        ->orWhere('outcome', 'Rejected');
                    });
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._rejected_table';
                break;
            case 'followUp':
                $query->where('status', Encounter::STATUS_FOLLOW_UP);
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._followup_table';
                break;
            case 'completedToday':
                $dateFrom = $request->get('date_from', today()->format('Y-m-d'));
                $dateTo = $request->get('date_to', today()->format('Y-m-d'));
                $query->whereNotIn('status', [Encounter::STATUS_REFERRED, Encounter::STATUS_FOLLOW_UP, Encounter::STATUS_ADMITTED, Encounter::STATUS_CANCELLED])
                    ->whereHas('consultations', function ($q) use ($dateFrom, $dateTo) {
                        $q->where('status', ClinicalConsultation::STATUS_COMPLETED)->whereDate('updated_at', '>=', $dateFrom)->whereDate('updated_at', '<=', $dateTo);
                    });
                if ($request->filled('doctor')) $query->whereHas('consultations', fn($q) => $q->where('doctor_id', $request->doctor));
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._completed_table';
                break;
            case 'noShow':
                $query->where('status', Encounter::STATUS_CANCELLED)
                    ->where('outcome', 'No Show');
                if ($request->filled('program')) $query->where('program_id', $request->program);
                $partial = 'doctor.queue._noshow_table';
                break;
            default:
                return response()->json(['error' => 'Invalid tab'], 400);
        }

        $totalGroups = (clone $query)->distinct('encounters.patient_id')->count('encounters.patient_id');
        $totalEncounters = (clone $query)->count();
        $lastPage = max((int) ceil($totalGroups / $perPage), 1);
        $page = min($page, $lastPage);

        $groupQuery = (clone $query)->select('encounters.patient_id')->groupBy('encounters.patient_id');
        if ($tab === 'triaged') {
            $groupQuery
                ->selectRaw('MAX(encounters.created_at) as latest_created_at')
                ->selectRaw("MIN((SELECT CASE WHEN LOWER(overall_priority) IN ('red','critical','high') THEN 1 WHEN LOWER(overall_priority) IN ('yellow','urgent','orange') THEN 2 ELSE 3 END FROM vital_signs WHERE encounter_id = encounters.id ORDER BY created_at DESC LIMIT 1)) as min_priority")
                ->orderByRaw('COALESCE(min_priority, 3) ASC')
                ->orderByDesc('latest_created_at');
        } else {
            $groupQuery
                ->selectRaw('MAX(encounters.updated_at) as latest_updated_at')
                ->orderByDesc('latest_updated_at');
        }

        $pagePatientIds = $groupQuery->forPage($page, $perPage)->pluck('patient_id')->all();

        $patientGroups = collect();
        if (!empty($pagePatientIds)) {
            $encountersQuery = (clone $query)
                ->with([
                    'patient.beneficiary',
                    'patient.spouse',
                    'patient.child',
                    'vitalSigns',
                    'program',
                    'consultations.doctor',
                    'admission.ward',
                    'admission.bed',
                    'admission.admittedBy',
                    'facilityClaim',
                ])
                ->whereIn('encounters.patient_id', $pagePatientIds);

            if ($tab === 'triaged') {
                $encountersQuery->orderByDesc('encounters.created_at')->orderByDesc('encounters.id');
            } else {
                $encountersQuery->orderByDesc('encounters.updated_at')->orderByDesc('encounters.created_at');
            }

            $grouped = $encountersQuery->get()->groupBy('patient_id');
            foreach ($pagePatientIds as $pid) {
                $items = $grouped->get($pid);
                if ($items && $items->isNotEmpty()) {
                    $patientGroups->push((object) [
                        'patient_id' => $pid,
                        'primary'    => $items->first(),
                        'older'      => $items->slice(1)->values(),
                        'total'      => $items->count(),
                    ]);
                }
            }
        }

        $pageStartIndex = ($page - 1) * $perPage;

        return response()->json([
            'html'             => view($partial, compact('patientGroups', 'pageStartIndex'))->render(),
            'count'            => $totalGroups,
            'total_encounters' => $totalEncounters,
            'pages'            => $lastPage,
            'page'             => $page,
        ]);
    }

    /**
     * Start Consultation - View patient details and start consultation
     */
    public function startConsultation(Request $request, Encounter $encounter, $step = null)
    {
        $encounter->load(['patient', 'vitalSigns.takenBy', 'program', 'consultations.diagnoses', 'consultations.procedures', 'consultations.prescriptions.items.drug']);
        
        // Allow editing if consultation is still in-progress, active, draft, or pending; only redirect when completed
        $existingConsultation = $encounter->consultations->first();
        if ($existingConsultation && !in_array($existingConsultation->status, [
            ClinicalConsultation::STATUS_IN_PROGRESS, 
            ClinicalConsultation::STATUS_ACTIVE, 
            ClinicalConsultation::STATUS_DRAFT, 
            ClinicalConsultation::STATUS_PENDING
        ])) {
            // Check if this encounter has a rejected referral or rejected status; if so, permit doctor to continue/edit details
            $hasRejectedReferral = DB::table('service_referrals')
                ->where('encounter_id', $encounter->id)
                ->where('referral_type', 'patient')
                ->where(function($q) {
                    $q->where('status', 'rejected')->orWhere('approval_status', 'rejected');
                })
                ->exists();

            if ($hasRejectedReferral || $encounter->status === 'rejected' || $encounter->outcome === 'Rejected') {
                $existingConsultation->update(['status' => ClinicalConsultation::STATUS_IN_PROGRESS]);
                $encounter->update(['status' => Encounter::STATUS_IN_CONSULTATION, 'outcome' => null]);
            } else {
                return redirect()->route('doctor.consultation.show', $existingConsultation)
                    ->with('info', 'Consultation already completed for this encounter.');
            }
        }
        
        // Find rejected referral details if any to inform the doctor
        $rejectedReferral = DB::table('service_referrals')
            ->where('encounter_id', $encounter->id)
            ->where('referral_type', 'patient')
            ->where(function($q) {
                $q->where('status', 'rejected')->orWhere('approval_status', 'rejected');
            })
            ->orderByDesc('created_at')
            ->first();
        $rejectedReferralFacility = $rejectedReferral ? Facility::find($rejectedReferral->to_facility_id) : null;
        
        // Patient history is lazy-loaded via AJAX when the doctor clicks "View Past Medical History"
        $patientHistory = collect();
        
        // Get ICD codes for diagnosis selection
        // Use binary collation so '&' (ASCII 38) sorts before digits,
        // keeping postcoordination codes (e.g. 1A00&XN8P1) adjacent to their base code (1A00)
        $icdCodes = IcdCode::orderByRaw('code COLLATE utf8mb4_bin')->get();
        
        // Get drugs for prescription, excluding those already sent to pharmacy for this encounter
        $sentDrugIds = $encounter->consultations
            ->flatMap(fn($c) => $c->prescriptions)
            ->flatMap(fn($rx) => $rx->items)
            ->pluck('drug_id')
            ->unique()
            ->toArray();
        $drugs = Drug::whereNotIn('id', $sentDrugIds)->orderBy('name')->get();

        // Fetch all service items grouped by category > type, with Lab/Rad categories first
        $rawServices = DB::table('service_items')
            ->join('service_types', 'service_items.service_type_id', '=', 'service_types.id')
            ->join('service_categories', 'service_types.service_category_id', '=', 'service_categories.id')
            ->select(
                'service_categories.id as cat_id',
                'service_categories.name as cat_name',
                'service_types.name as type_name',
                'service_items.id as id',
                'service_items.name as item_name'
            )
            ->orderBy('service_categories.name')
            ->orderBy('service_types.name')
            ->orderBy('service_items.name')
            ->get()
            ->groupBy('cat_name');

        // Sort: Lab categories first, Rad second, everything else alphabetically
        $labCats = []; $radCats = []; $otherCats = [];
        foreach ($rawServices as $catName => $items) {
            $lower = strtolower($catName);
            if (str_contains($lower, 'laboratory') || str_contains($lower, 'haematolog') || str_contains($lower, 'hematolog')) {
                $labCats[$catName] = $items;
            } elseif (str_contains($lower, 'radiolog')) {
                $radCats[$catName] = $items;
            } else {
                $otherCats[$catName] = $items;
            }
        }
        ksort($otherCats);
        $serviceCategories = collect($labCats + $radCats + $otherCats);

        $savedData = session('consultation_draft_' . $encounter->id, []);

        // Fetch service names already sent to lab for this encounter (active orders + active referrals only)
        $orderedServiceNames = DB::table('service_order_items')
            ->join('service_orders', 'service_order_items.service_order_id', '=', 'service_orders.id')
            ->join('service_items', 'service_order_items.service_item_id', '=', 'service_items.id')
            ->where('service_orders.encounter_id', $encounter->id)
            ->whereNotIn('service_orders.status', ['cancelled'])
            ->whereNotIn('service_order_items.status', ['cancelled'])
            ->pluck('service_items.name')
            ->merge(
                DB::table('service_referrals')
                    ->join('service_items', 'service_referrals.service_item_id', '=', 'service_items.id')
                    ->where('service_referrals.encounter_id', $encounter->id)
                    ->whereNotIn('service_referrals.status', ['cancelled'])
                    ->pluck('service_items.name')
            )
            ->unique()
            ->values();

        // If AJAX request (for refreshing Sent to Pharmacy panel), return only the panel fragment and updated drugs list
        if ($request->ajax() || $request->wantsJson()) {
            $sentPrescriptions = $encounter->consultations->flatMap(fn($c) => $c->prescriptions)->filter(fn($rx) => $rx->status !== \App\Models\Prescription::STATUS_CANCELLED);
            return response()->json([
                'panel' => view('doctor.consultation._sent_to_pharmacy_panel', compact('sentPrescriptions'))->render(),
                'drugs' => $drugs->map(fn($d) => ['id' => $d->id, 'name' => $d->name])
            ]);
        }

        $facilities = Facility::orderBy('name')->get();

        $wards = Ward::where('facility_id', Auth::user()->facility_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('doctor.consultation.create', compact('encounter', 'patientHistory', 'icdCodes', 'drugs', 'savedData', 'serviceCategories', 'orderedServiceNames', 'facilities', 'wards', 'step', 'rejectedReferral', 'rejectedReferralFacility'));
    }


    /**
     * Drug search API - returns drugs with stock info for the doctor's facility
     */
    public function drugSearch(Request $request)
    {
        $q = trim($request->input('q', ''));
        $exclude = (array) $request->input('exclude', []);
        $facilityId = $request->input('facility_id') ?: Auth::user()?->facility_id;
        $programId = $request->input('program_id');

        // Allow 2 or more characters, or empty to list top in-stock drugs for the facility
        if (strlen($q) > 0 && strlen($q) < 2) {
            return response()->json([]);
        }

        $query = Drug::whereNotIn('id', $exclude);

        if (!empty($q)) {
            $query->where(function($query) use ($q) {
                $query->where('name', 'LIKE', "%{$q}%")
                      ->orWhere('strength', 'LIKE', "%{$q}%")
                      ->orWhere('dosage_form', 'LIKE', "%{$q}%")
                      ->orWhere('description', 'LIKE', "%{$q}%");
            });
        }

        // Order relevance:
        // 1. Drugs with available stock in the facility first
        // 2. Exact or prefix match on name (name LIKE 'q%')
        // 3. Name contains q (name LIKE '%q%')
        // 4. Alphabetical by name
        if ($facilityId) {
            $query->select('drugs.*')
                ->selectRaw('(
                    SELECT COALESCE(SUM(quantity_remaining), 0)
                    FROM drug_stocks
                    WHERE drug_stocks.drug_id = drugs.id
                      AND drug_stocks.facility_id = ?
                      AND drug_stocks.status = "approved"
                      AND drug_stocks.quantity_remaining > 0
                ) as available_facility_stock', [$facilityId]);

            if (!empty($q)) {
                $query->orderByRaw('available_facility_stock > 0 DESC')
                      ->orderByRaw('CASE WHEN drugs.name LIKE ? THEN 1 WHEN drugs.name LIKE ? THEN 2 ELSE 3 END', ["{$q}%", "%{$q}%"])
                      ->orderBy('drugs.name');
            } else {
                // When q is empty, show in-stock drugs for this facility
                $query->whereRaw('(
                    SELECT COALESCE(SUM(quantity_remaining), 0)
                    FROM drug_stocks
                    WHERE drug_stocks.drug_id = drugs.id
                      AND drug_stocks.facility_id = ?
                      AND drug_stocks.status = "approved"
                      AND drug_stocks.quantity_remaining > 0
                ) > 0', [$facilityId])
                ->orderBy('drugs.name');
            }
        } else {
            if (!empty($q)) {
                $query->orderByRaw('CASE WHEN name LIKE ? THEN 1 WHEN name LIKE ? THEN 2 ELSE 3 END', ["{$q}%", "%{$q}%"])
                      ->orderBy('name');
            } else {
                $query->orderBy('name');
            }
        }

        $drugs = $query->limit(40)->get()
            ->map(function($drug) use ($facilityId, $programId) {
                $facilityStock = 0;
                $programStock = 0;

                if ($facilityId) {
                    $facilityStock = isset($drug->available_facility_stock)
                        ? (int) $drug->available_facility_stock
                        : (int) $drug->stocks()
                            ->where('facility_id', $facilityId)
                            ->where('status', 'approved')
                            ->where('quantity_remaining', '>', 0)
                            ->sum('quantity_remaining');

                    if ($programId) {
                        $programStock = (int) $drug->stocks()
                            ->where('facility_id', $facilityId)
                            ->where(fn($q) => $q->where('program_id', $programId)->orWhereNull('program_id'))
                            ->where('status', 'approved')
                            ->where('quantity_remaining', '>', 0)
                            ->sum('quantity_remaining');
                    } else {
                        $programStock = $facilityStock;
                    }
                }

                $effectiveStock = ($programStock > 0) ? $programStock : $facilityStock;
                $status = $effectiveStock === 0 ? 'out' : ($effectiveStock < 10 ? 'low' : 'in');

                return [
                    'id'             => $drug->id,
                    'name'           => $drug->name,
                    'dosage_form'    => $drug->dosage_form ?? '',
                    'strength'       => $drug->strength ?? '',
                    'unit'           => $drug->unit ?? '',
                    'unit_price'     => (float) ($drug->unit_price ?? 0),
                    'description'    => $drug->description ?? '',
                    'stock'          => $effectiveStock,
                    'program_stock'  => $programStock,
                    'facility_stock' => $facilityStock,
                    'stock_status'   => $status,
                    'facility_id'    => $drug->facility_id,
                ];
            });

        return response()->json($drugs);
    }

    /**
     * Update Clinical Assessment (Step 1) - saves presenting complaints, physical exam, and provisional diagnoses
     */
    public function updateClinicalAssessment(Request $request, Encounter $encounter)
    {
        $request->validate([
            'presenting_complaints'   => 'required|string',
            'past_medical_history'    => 'required|string',
            'physical_examination'    => 'required|string',
            'provisional_diagnosis'   => 'required|array|min:1',
            'provisional_diagnosis.*' => 'required|exists:icd_codes,id',
        ], [
            'past_medical_history.required'  => 'Past medical history is required.',
            'presenting_complaints.required' => 'History taking / presenting complaints are required.',
            'physical_examination.required'  => 'Physical examination findings are required.',
            'provisional_diagnosis.required' => 'Please select at least one provisional diagnosis.',
            'provisional_diagnosis.min'      => 'Please select at least one provisional diagnosis.',
        ]);

        DB::beginTransaction();
        try {
            $consultation = ClinicalConsultation::updateOrCreate(
                ['encounter_id' => $encounter->id],
                [
                    'doctor_id'             => Auth::id(),
                    'presenting_complaints' => $request->presenting_complaints,
                    'past_medical_history'  => $request->past_medical_history,
                    'physical_examination'  => $request->physical_examination,
                    'status'                => ClinicalConsultation::STATUS_IN_PROGRESS,
                ]
            );

            // Rebuild provisional diagnoses
            ClinicalDiagnosis::where('clinical_consultation_id', $consultation->id)
                ->where('diagnosis_type', 'Provisional')
                ->delete();

            foreach (array_filter((array) $request->provisional_diagnosis) as $diagId) {
                ClinicalDiagnosis::create([
                    'clinical_consultation_id' => $consultation->id,
                    'icd_code_id'              => $diagId,
                    'diagnosis_type'           => 'Provisional',
                ]);
            }

            // Move encounter into "In Consultation" the moment a doctor first opens the step-by-step form.
            // Only advance from pre-consultation statuses; never overwrite a terminal status.
            $preConsultationStatuses = [
                Encounter::STATUS_TRIAGED,
                Encounter::STATUS_REGISTERED,
                Encounter::STATUS_WAITING,
            ];
            if (in_array($encounter->status, $preConsultationStatuses)) {
                $encounter->update(['status' => Encounter::STATUS_IN_CONSULTATION]);
            }

            // Also persist to session draft
            $draft = session('consultation_draft_' . $encounter->id, []);
            $draft['presenting_complaints'] = $request->presenting_complaints;
            $draft['past_medical_history'] = $request->past_medical_history;
            $draft['physical_examination'] = $request->physical_examination;
            $draft['provisional_diagnosis'] = array_filter((array) $request->provisional_diagnosis);
            session(['consultation_draft_' . $encounter->id => $draft]);

            DB::commit();
            return response()->json(['success' => true, 'message' => 'Clinical assessment updated.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to save: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Lazy-load past encounters, triage vitals, consultations, investigations, and prescriptions for a patient.
     */
    public function pastMedicalHistory(Encounter $encounter)
    {
        $patientId = $encounter->patient_id;
        $totalCount = 0;
        $pastEncounters = collect();

        if ($patientId) {
            $baseQuery = Encounter::where('patient_id', $patientId)
                ->where('id', '!=', $encounter->id);

            $totalCount = (clone $baseQuery)->count();

            $pastEncounters = $baseQuery->with([
                    'facility',
                    'program',
                    'vitalSigns.takenBy',
                    'consultations.doctor',
                    'consultations.diagnoses.icdCode',
                    'consultations.prescriptions.items.drug',
                    'consultations.procedures',
                    'serviceOrders.items.serviceItem',
                    'serviceOrders.items.latestResult.reportedBy',
                    'admissions.ward',
                    'admissions.bed',
                    'serviceReferrals.toFacility',
                    'serviceReferrals.serviceItem',
                ])
                ->orderByDesc('visit_date')
                ->orderByDesc('created_at')
                ->take(25)
                ->get();
        }

        return response()->json([
            'html'  => view('doctor.consultation._past_medical_history', compact('pastEncounters', 'totalCount'))->render(),
            'count' => $totalCount,
        ]);
    }

    /**
     * Update Confirmed Diagnosis (Step 3) - saves confirmed diagnoses
     */
    public function updateConfirmedDiagnosis(Request $request, Encounter $encounter)
    {
        $request->validate([
            'confirmed_diagnosis'   => 'required|array|min:1',
            'confirmed_diagnosis.*' => 'required|exists:icd_codes,id',
        ], [
            'confirmed_diagnosis.required' => 'Please select at least one confirmed diagnosis.',
            'confirmed_diagnosis.min'      => 'Please select at least one confirmed diagnosis.',
        ]);

        DB::beginTransaction();
        try {
            // Ensure consultation exists
            $consultation = ClinicalConsultation::firstOrCreate(
                ['encounter_id' => $encounter->id],
                [
                    'doctor_id' => Auth::id(),
                    'status'    => ClinicalConsultation::STATUS_IN_PROGRESS,
                ]
            );

            // Rebuild confirmed diagnoses
            ClinicalDiagnosis::where('clinical_consultation_id', $consultation->id)
                ->where('diagnosis_type', 'Confirmed')
                ->delete();

            foreach (array_filter((array) $request->confirmed_diagnosis) as $diagId) {
                ClinicalDiagnosis::create([
                    'clinical_consultation_id' => $consultation->id,
                    'icd_code_id'              => $diagId,
                    'diagnosis_type'           => 'Confirmed',
                ]);
            }

            // Also persist to session draft
            $draft = session('consultation_draft_' . $encounter->id, []);
            $draft['confirmed_diagnosis'] = array_filter((array) $request->confirmed_diagnosis);
            session(['consultation_draft_' . $encounter->id => $draft]);

            DB::commit();
            return response()->json(['success' => true, 'message' => 'Confirmed diagnosis updated.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to save: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Send Prescriptions to Pharmacy
     */
    public function sendToPharmacy(Request $request, Encounter $encounter)
    {
        $request->validate([
            'drug_items'            => 'required|array|min:1',
            'drug_items.*.drug_id'  => 'required|exists:drugs,id',
        ]);

        DB::beginTransaction();
        try {
            $consultation = ClinicalConsultation::firstOrCreate(
                ['encounter_id' => $encounter->id],
                [
                    'doctor_id' => Auth::id(),
                    'status'    => ClinicalConsultation::STATUS_IN_PROGRESS,
                ]
            );

            // Generate a unique prescription number
            $prescriptionNumber = 'RX-' . now()->format('Ymd') . '-' . strtoupper(substr(str_shuffle(str_repeat('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ', 5)), 0, 6));

            $prescription = Prescription::create([
                'clinical_consultation_id' => $consultation->id,
                'prescription_number'      => $prescriptionNumber,
                'prescribed_by'            => Auth::id(),
                'status'                   => Prescription::STATUS_PENDING,
                'prescription_date'        => now(),
            ]);

            $addedCount = 0;
            foreach ($request->drug_items as $item) {
                if (empty($item['drug_id'])) continue;
                
                $freq = (int) ($item['frequency'] ?? 3);
                $dur  = (int) ($item['duration']  ?? 5);
                
                PrescriptionItem::create([
                    'prescription_id'   => $prescription->id,
                    'drug_id'           => $item['drug_id'],
                    'dosage'            => $item['dosage']       ?? 'As directed',
                    'frequency'         => $freq,
                    'duration'          => $dur,
                    'quantity'          => $freq * $dur,
                    'instructions'      => $item['instructions'] ?? null,
                    'dispensing_status' => PrescriptionItem::STATUS_PENDING,
                ]);
                $addedCount++;
            }

            if ($addedCount > 0) {
                EncounterAction::create([
                    'encounter_id' => $encounter->id,
                    'user_id'      => Auth::id(),
                    'action_type'  => ActionType::PRESCRIPTION,
                    'description'  => $addedCount . ' medication(s) prescribed.',
                    'action_time'  => now(),
                ]);
            }

            DB::commit();
            return response()->json([
                'success'     => true, 
                'message'     => 'Prescription sent to pharmacy successfully. What would you like to do next?',
                'show_choice' => true
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to send to pharmacy: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Update Procedures - saves consultation procedures
     */
    public function updateProcedures(Request $request, Encounter $encounter)
    {
        $request->validate([
            'procedures'   => 'required|array|min:1',
            'procedures.*' => 'required|string',
        ]);

        DB::beginTransaction();
        try {
            $consultation = ClinicalConsultation::firstOrCreate(
                ['encounter_id' => $encounter->id],
                [
                    'doctor_id' => Auth::id(),
                    'status'    => ClinicalConsultation::STATUS_IN_PROGRESS,
                ]
            );

            // Rebuild procedures
            \App\Models\ConsultationProcedure::where('clinical_consultation_id', $consultation->id)->delete();

            foreach ($request->procedures as $procName) {
                \App\Models\ConsultationProcedure::create([
                    'clinical_consultation_id' => $consultation->id,
                    'procedure_name'           => $procName,
                    'procedure_date'           => now(),
                    'performed_by'             => Auth::id(),
                ]);
            }

            DB::commit();
            return response()->json(['success' => true, 'message' => 'Procedures updated.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to save procedures: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Refer Patient — creates a patient-level referral in service_referrals
     */
    public function referPatient(Request $request, Encounter $encounter)
    {
        $request->validate([
            'to_facility_id' => 'required|exists:facilities,id',
            'reason'         => 'required|string|max:2000',
            'clinical_findings' => 'nullable|string|max:2000',
        ]);

        DB::beginTransaction();
        try {
            $facilityId = Auth::user()->facility_id;

            // Check if a patient referral already exists for this encounter
            $existing = DB::table('service_referrals')
                ->where('encounter_id', $encounter->id)
                ->where('referral_type', 'patient')
                ->whereNull('service_item_id')
                ->first();

            if ($existing && !in_array($existing->status, ['pending', 'rejected', 'cancelled'])) {
                return response()->json(['error' => 'A referral already exists and is ' . $existing->status . '.'], 422);
            }

            $data = [
                'encounter_id'     => $encounter->id,
                'from_facility_id' => $facilityId,
                'to_facility_id'   => $request->to_facility_id,
                'referral_type'    => 'patient',
                'service_item_id'  => null,
                'reason'           => $request->reason . ($request->clinical_findings ? "\n\nClinical Findings: " . $request->clinical_findings : ''),
                'status'           => 'pending',
                'approval_status'  => 'pending',
                'rejection_reason' => null,
                'rejected_by'      => null,
                'rejected_at'      => null,
                'updated_at'       => now(),
            ];

            if ($existing) {
                DB::table('service_referrals')->where('id', $existing->id)->update($data);
            } else {
                $data['created_at'] = now();
                DB::table('service_referrals')->insert($data);
            }

            // Update original encounter status to Referred
            $encounter->update(['status' => Encounter::STATUS_REFERRED, 'outcome' => 'Referred']);

            // Ensure consultation exists and mark completed
            $consultation = ClinicalConsultation::firstOrCreate(
                ['encounter_id' => $encounter->id],
                ['doctor_id' => Auth::id(), 'status' => ClinicalConsultation::STATUS_IN_PROGRESS]
            );
            $consultation->update(['status' => ClinicalConsultation::STATUS_COMPLETED]);

            // Log action on original encounter
            $toFacility = Facility::find($request->to_facility_id);
            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => Auth::id(),
                'action_type'  => ActionType::CONSULTATION,
                'description'  => 'Patient referred to ' . ($toFacility->name ?? 'facility') . '. Reason: ' . Str::limit($request->reason, 100),
                'action_time'  => now(),
            ]);

            DB::commit();
            
            // Get the referral ID
            $referral = DB::table('service_referrals')
                ->where('encounter_id', $encounter->id)
                ->where('referral_type', 'patient')
                ->whereNull('service_item_id')
                ->first();

            if ($referral) {
                $existingAuth = DB::table('authorizations')
                    ->where('service_referral_id', $referral->id)
                    ->first();

                if (!$existingAuth) {
                    // Generate and save authorization code
                    $authCode = 'AUTH' . date('Ymd') . str_pad($referral->id % 10000, 4, '0', STR_PAD_LEFT);
                    
                    // Ensure auth code is unique
                    while (DB::table('authorizations')->where('authorization_code', $authCode)->exists()) {
                        $authCode = 'AUTH' . date('Ymd') . rand(1000, 9999);
                    }

                    DB::table('authorizations')->insert([
                        'authorization_code' => $authCode,
                        'patient_id' => $encounter->patient_id,
                        'encounter_id' => $encounter->id,
                        'service_referral_id' => $referral->id,
                        'approved_by' => auth()->user()->id,
                        'expires_at' => now()->addDays(30),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('authorizations')
                        ->where('id', $existingAuth->id)
                        ->update([
                            'updated_at' => now(),
                        ]);
                }
            }
            
            return response()->json([
                'success' => true,
                'message' => 'Patient referred to ' . ($toFacility->name ?? 'facility') . ' successfully.',
                'referral_id' => $referral ? $referral->id : null,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to refer patient: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Generate Referral Slip PDF (or printable HTML view when ?print=1)
     */
    public function generateReferralPdf(Request $request, $referralId)
    {
        $referral = DB::table('service_referrals')->where('id', $referralId)->first();
        if (!$referral) {
            abort(404, 'Referral not found');
        }

        $encounter = Encounter::with('patient')->find($referral->encounter_id);
        if (!$encounter) {
            abort(404, 'Encounter not found');
        }

        $fromFacility = Facility::find($referral->from_facility_id);
        $toFacility = Facility::find($referral->to_facility_id);
        
        // Get authorization code from authorizations table
        $authorization = DB::table('authorizations')
            ->where('service_referral_id', $referral->id)
            ->first();
        $authCode = $authorization ? $authorization->authorization_code : 'N/A';

        // Get consultation data for diagnosis, investigation, etc.
        $consultation = ClinicalConsultation::with('diagnoses.icdCode')
            ->where('encounter_id', $encounter->id)
            ->first();
        $diagnosis = '';
        $investigation = '';
        $presentation = '';
        
        if ($consultation) {
            $confirmedDx = $consultation->diagnoses->where('diagnosis_type', 'Confirmed');
            $dxList = $confirmedDx->isNotEmpty() ? $confirmedDx : $consultation->diagnoses;
            $diagnosis = $dxList->map(function ($d) {
                if (!$d->icdCode) {
                    return null;
                }
                return trim(($d->icdCode->code ?? '') . ' - ' . ($d->icdCode->description ?? ''), ' -');
            })->filter()->implode(', ');

            $serviceOrders = ServiceOrder::where('encounter_id', $encounter->id)->with('serviceOrderItems.serviceItem')->get();
            $investigations = [];
            foreach ($serviceOrders as $order) {
                foreach ($order->serviceOrderItems as $item) {
                    if ($item->serviceItem) {
                        $investigations[] = $item->serviceItem->name;
                    }
                }
            }
            $investigation = implode(', ', $investigations);
        }

        // Get vital signs for presentation, falling back to presenting complaints / reason for visit
        $vitalSigns = $encounter->vitalSigns->first();
        if ($vitalSigns) {
            $symptoms = [];
            if ($vitalSigns->complaint) $symptoms[] = strtoupper($vitalSigns->complaint);
            if ($vitalSigns->symptoms) $symptoms[] = strtoupper($vitalSigns->symptoms);
            $presentation = implode(' * ', $symptoms);
        }
        if (!$presentation) {
            $presentation = trim((string) ($consultation->presenting_complaints ?? $encounter->reason_for_visit ?? ''));
        }

        // Parse referral reason to extract clinical findings and separate reason
        $referralReason = $referral->reason ?? '';
        $parsedClinicalFindings = '';
        $actualReason = '';

        if (stripos($referralReason, 'Clinical Findings:') !== false) {
            $parts = explode('Clinical Findings:', $referralReason, 2);
            $actualReason = trim($parts[0]);
            $parsedClinicalFindings = trim($parts[1]);
        } else {
            $actualReason = $referralReason;
        }

        $clinicalFindings = $parsedClinicalFindings
            ?: trim((string) ($consultation?->clinical_note ?? ''))
            ?: trim((string) ($consultation?->physical_examination ?? ''));

        // Convert logo to base64 for domPDF
        $logoPath = public_path('assets/images/logo.png');
        $logoBase64 = '';
        if (file_exists($logoPath)) {
            $logoData = file_get_contents($logoPath);
            $logoBase64 = 'data:image/png;base64,' . base64_encode($logoData);
        }

        // Convert patient photo to base64 for domPDF
        $patientPhotoBase64 = '';
        $patientPhotoUrl = $encounter->patient->enrollee_photo ?? null;
        if ($patientPhotoUrl) {
            if (str_starts_with($patientPhotoUrl, 'data:')) {
                $patientPhotoBase64 = $patientPhotoUrl;
            } elseif (str_starts_with($patientPhotoUrl, 'http')) {
                try {
                    $photoData = @file_get_contents($patientPhotoUrl);
                    if ($photoData) {
                        $extension = pathinfo(parse_url($patientPhotoUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'jpg';
                        $patientPhotoBase64 = 'data:image/' . $extension . ';base64,' . base64_encode($photoData);
                    }
                } catch (\Exception $e) {
                    // Photo fetch failed, continue without photo
                }
            } elseif (file_exists(public_path($patientPhotoUrl))) {
                $photoData = file_get_contents(public_path($patientPhotoUrl));
                $extension = pathinfo($patientPhotoUrl, PATHINFO_EXTENSION) ?: 'jpg';
                $patientPhotoBase64 = 'data:image/' . $extension . ';base64,' . base64_encode($photoData);
            }
        }

        $data = [
            'authorization_code' => $authCode,
            'boschma_number' => $encounter->patient->enrollee_number ?? 'N/A',
            'beneficiary_name' => $encounter->patient->enrollee_name ?? 'N/A',
            'phone_number' => $encounter->patient->enrollee_phone ?? 'N/A',
            'from_facility' => $fromFacility->name ?? 'N/A',
            'facility_referred_to' => $toFacility->name ?? 'N/A',
            'presentation' => $presentation,
            'clinical_findings' => $clinicalFindings,
            'investigation' => $investigation,
            'diagnosis' => $diagnosis,
            'reason_for_referral' => $actualReason,
            'treatment_before_referral' => 'NONE',
            'date' => $referral->created_at ? \Carbon\Carbon::parse($referral->created_at) : now(),
            'encounter' => $encounter,
            'logo_base64' => $logoBase64,
            'patient_photo_base64' => $patientPhotoBase64,
            'download_url' => route('doctor.consultation.referral-pdf', $referralId),
        ];

        if ($request->boolean('print')) {
            return view('doctor.consultation._referral_slip', array_merge($data, ['auto_print' => true]));
        }

        $pdf = \PDF::loadView('doctor.consultation._referral_slip', array_merge($data, ['auto_print' => false]));
        return $pdf->download('referral_slip_' . $referralId . '.pdf');
    }

    /**
     * Discharge or Admit Patient — finalises the encounter
     */
    public function dischargePatient(Request $request, Encounter $encounter)
    {
        $rules = [
            'outcome'        => 'required|in:Treated,Admit,Follow-up',
            'clinical_note'  => 'nullable|string|max:5000',
            'follow_up_date' => 'nullable|date|after:today',
        ];

        // Admission-specific validation
        if ($request->outcome === 'Admit') {
            $rules['admission_date']         = 'required|date';
            $rules['ward_id']                = 'required|exists:wards,id';
            $rules['bed_id']                 = 'nullable|exists:beds,id';
            $rules['admission_type']         = 'required|in:emergency,elective,observation';
            $rules['condition_on_admission'] = 'nullable|string|max:500';
            $rules['admission_notes']        = 'nullable|string|max:2000';
        }

        $request->validate($rules);

        // Check for pending lab or pharmacy orders before allowing discharge
        if ($request->outcome === 'Treated') {
            \Log::info('Checking pending orders for discharge - Encounter ID: ' . $encounter->id);
            
            // Check for pending lab orders by looking at ServiceOrderItem statuses directly
            $pendingLabOrderItems = ServiceOrderItem::whereHas('serviceOrder', function($q) use ($encounter) {
                    $q->where('encounter_id', $encounter->id);
                })
                ->where('status', 'pending')
                ->exists();
            
            // Get details of pending lab order items for debugging
            $pendingLabOrderItemDetails = ServiceOrderItem::whereHas('serviceOrder', function($q) use ($encounter) {
                    $q->where('encounter_id', $encounter->id);
                })
                ->where('status', 'pending')
                ->with(['serviceOrder', 'serviceItem'])
                ->get(['id', 'status', 'service_order_id', 'service_item_id']);

            $pendingPharmacyOrders = Prescription::whereHas('consultation', function($q) use ($encounter) {
                    $q->where('encounter_id', $encounter->id);
                })
                ->whereIn('status', [Prescription::STATUS_PENDING, Prescription::STATUS_PARTIAL])
                ->exists();

            \Log::info('Pending lab order items: ' . ($pendingLabOrderItems ? 'YES' : 'NO'));
            if ($pendingLabOrderItems) {
                foreach ($pendingLabOrderItemDetails as $item) {
                    \Log::info('  - ServiceOrderItem ID: ' . $item->id . ', Status: ' . $item->status . ', Service: ' . ($item->serviceItem->service->name ?? 'N/A'));
                }
            }
            \Log::info('Pending pharmacy orders: ' . ($pendingPharmacyOrders ? 'YES' : 'NO'));

            if ($pendingLabOrderItems) {
                $message = 'Cannot discharge patient with pending laboratory orders. Please complete or cancel these orders first.';
                \Log::info('Discharge blocked: ' . $message);
                return response()->json(['error' => $message], 422);
            }
            
            \Log::info('Discharge allowed - no pending orders found');
        }

        DB::beginTransaction();
        try {
            $outcome = $request->outcome;

            // Map outcome to encounter status
            $statusMap = [
                'Treated'   => Encounter::STATUS_COMPLETED,
                'Admit'     => Encounter::STATUS_ADMITTED,
                'Follow-up' => Encounter::STATUS_FOLLOW_UP,
            ];

            // Debug logging
            \Log::info("DischargePatient - Outcome: {$outcome}, Status: " . ($statusMap[$outcome] ?? 'DEFAULT_COMPLETED'));

            // Ensure consultation exists
            $consultation = ClinicalConsultation::firstOrCreate(
                ['encounter_id' => $encounter->id],
                ['doctor_id' => Auth::id(), 'status' => ClinicalConsultation::STATUS_IN_PROGRESS]
            );

            // Only complete consultation for Treated outcome
            // For Admit and Follow-up, keep consultation active as patient is still in care
            if ($outcome === 'Admit' || $outcome === 'Follow-up') {
                // For admission and follow-up, just add note without completing consultation
                if ($request->clinical_note) {
                    $existingNote = $consultation->clinical_note ?? '';
                    $notePrefix = $outcome === 'Admit' ? 'Admission Note: ' : 'Follow-up Note: ';
                    $consultation->update([
                        'clinical_note' => trim($existingNote . "\n\n" . $notePrefix . $request->clinical_note)
                    ]);
                }
            } else {
                // For Treated, complete consultation
                $updateData = ['status' => ClinicalConsultation::STATUS_COMPLETED];
                if ($request->clinical_note) {
                    $existingNote = $consultation->clinical_note ?? '';
                    $updateData['clinical_note'] = trim($existingNote . "\n\nDischarge Note: " . $request->clinical_note);
                }
                $consultation->update($updateData);
            }

            // Update encounter
            $encounterUpdate = [
                'status'  => $statusMap[$outcome] ?? Encounter::STATUS_COMPLETED,
                'outcome' => $outcome,
            ];
            \Log::info("Updating encounter {$encounter->id} to status: {$encounterUpdate['status']}");
            if ($outcome === 'Follow-up' && $request->follow_up_date) {
                $encounterUpdate['follow_up_date'] = $request->follow_up_date;
            }
            $encounter->update($encounterUpdate);

            // Handle admission: create record + mark bed occupied
            if ($outcome === 'Admit') {
                // Check if encounter already has an active admission
                $existingAdmission = Admission::where('encounter_id', $encounter->id)
                    ->where('is_active', true)
                    ->first();
                
                if ($existingAdmission) {
                    return back()->with('error', 'This patient already has an active admission for this encounter. Please discharge the current admission before admitting again.');
                }
                
                $admission = Admission::create([
                    'id'                     => (string) Str::uuid(),
                    'encounter_id'           => $encounter->id,
                    'patient_id'             => $encounter->patient_id,
                    'facility_id'            => Auth::user()->facility_id,
                    'ward_id'                => $request->ward_id,
                    'bed_id'                 => $request->bed_id,
                    'consultant_id'          => Auth::id(),
                    'admitted_by'            => Auth::id(),
                    'admission_date'         => $request->admission_date,
                    'admission_type'         => $request->admission_type,
                    'condition_on_admission' => $request->condition_on_admission,
                    'admission_notes'        => $request->admission_notes,
                    'is_active'              => true,
                ]);

                // Mark bed as occupied
                if ($request->bed_id) {
                    Bed::where('id', $request->bed_id)->update(['is_occupied' => true]);
                }

                $ward = Ward::find($request->ward_id);
                $bed  = $request->bed_id ? Bed::find($request->bed_id) : null;
                $desc = 'Patient admitted to ' . ($ward->name ?? 'ward')
                      . ($bed ? ', ' . $bed->name : '')
                      . '. Type: ' . ucfirst($request->admission_type) . '.';
            } else {
                // Check if patient has an active admission and discharge them
                $activeAdmission = Admission::where('encounter_id', $encounter->id)
                    ->where('is_active', true)
                    ->first();

                if ($activeAdmission) {
                    // Use provided discharge date, or default to now
                    $dischargeDate = $request->discharge_date ? \Carbon\Carbon::parse($request->discharge_date) : now();

                    // Discharge the patient from admission
                    $activeAdmission->update([
                        'is_active' => false,
                        'discharge_date' => $dischargeDate,
                    ]);
                    
                    // Free up the bed if one was assigned
                    if ($activeAdmission->bed_id) {
                        Bed::where('id', $activeAdmission->bed_id)->update(['is_occupied' => false]);
                    }
                    
                    $admissionInfo = ' Discharged from ' . ($activeAdmission->ward->name ?? 'ward') . 
                                   ($activeAdmission->bed ? ', ' . $activeAdmission->bed->name : '') . '.';
                }
                
                $desc = match($outcome) {
                    'Treated'   => 'Patient treated and discharged.' . ($admissionInfo ?? ''),
                    'Follow-up' => 'Patient scheduled for follow-up.' . ($request->follow_up_date ? ' Date: ' . $request->follow_up_date : '') . ($admissionInfo ?? ''),
                };
            }

            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => Auth::id(),
                'action_type'  => ActionType::CONSULTATION,
                'description'  => $desc,
                'action_time'  => now(),
            ]);

            DB::commit();
            return response()->json([
                'success' => true,
                'message' => $desc,
                'redirect' => route('doctor.queue'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed: ' . $e->getMessage()], 500);
        }
    }

    /**
     * AJAX: Get rooms for a ward (with available bed count)
     */
    public function getRoomsByWard(Ward $ward)
    {
        $rooms = Room::where('ward_id', $ward->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->withCount(['beds as available_beds' => function ($q) {
                $q->where('is_occupied', false)->where('is_active', true);
            }])
            ->get()
            ->map(fn($r) => [
                'id'             => $r->id,
                'name'           => $r->name,
                'available_beds' => $r->available_beds,
            ]);

        return response()->json($rooms);
    }

    /**
     * AJAX: Get available beds for a room
     */
    public function getBedsByRoom(Room $room)
    {
        $beds = Bed::where('room_id', $room->id)
            ->where('is_active', true)
            ->where('is_occupied', false)
            ->orderBy('name')
            ->get()
            ->map(fn($b) => [
                'id'   => $b->id,
                'name' => $b->name,
            ]);

        return response()->json($beds);
    }

    /**
     * Recall (delete) a pending prescription item — doctor only, before dispensation
     */
    public function recallPrescriptionItem(Request $request, PrescriptionItem $item)
    {
        $item->load(['drug', 'prescription.consultation.encounter']);

        if ($item->dispensing_status === PrescriptionItem::STATUS_DISPENSED) {
            return response()->json(['error' => 'Cannot recall an already dispensed item.'], 422);
        }

        DB::beginTransaction();
        try {
            $drugName = $item->drug?->name ?? 'Unknown drug';
            $prescription = $item->prescription;

            $item->delete();

            // Sync prescription status after deletion
            $prescription->load('items');
            $total     = $prescription->items->count();
            $dispensed = $prescription->items->where('dispensing_status', PrescriptionItem::STATUS_DISPENSED)->count();

            if ($total === 0) {
                // No items left — cancel the prescription
                $prescription->update(['status' => Prescription::STATUS_CANCELLED]);
            } elseif ($dispensed === $total) {
                // All remaining items are dispensed
                $prescription->update(['status' => Prescription::STATUS_DISPENSED]);
            } elseif ($dispensed > 0) {
                // Some dispensed, some pending
                $prescription->update(['status' => Prescription::STATUS_PARTIAL]);
            } else {
                // All pending
                $prescription->update(['status' => Prescription::STATUS_PENDING]);
            }

            // Log action
            $encounter = $prescription->consultation?->encounter;
            if ($encounter) {
                EncounterAction::create([
                    'encounter_id' => $encounter->id,
                    'user_id'      => Auth::id(),
                    'action_type'  => ActionType::PRESCRIPTION,
                    'description'  => 'Recalled (deleted) prescription item: ' . $drugName . '.',
                    'action_time'  => now(),
                ]);
            }

            DB::commit();
            return response()->json(['success' => true, 'message' => $drugName . ' recalled successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to recall item: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Store Consultation
     */
    public function storeConsultation(Request $request, Encounter $encounter)
    {
        $request->validate([
            'presenting_complaints'   => 'required|string',
            'past_medical_history'    => 'required|string',
            'physical_examination'    => 'required|string',
            'clinical_note'           => 'nullable|string',
            'investigation_required'  => 'nullable|string',
            'provisional_diagnosis'   => 'required|array|min:1',
            'provisional_diagnosis.*' => 'required|exists:icd_codes,id',
            'confirmed_diagnosis'     => 'required|array|min:1',
            'confirmed_diagnosis.*'   => 'required|exists:icd_codes,id',
            'outcome'                 => 'nullable|in:Improved,Refer,Admit,Discharged,Follow-up',
            'follow_up_date'          => 'nullable|date|after:today',
            'drug_items'              => 'nullable|array',
            'drug_items.*.drug_id'    => 'nullable|exists:drugs,id',
        ], [
            'past_medical_history.required'  => 'Past medical history is required.',
            'presenting_complaints.required' => 'History taking / presenting complaints are required.',
            'physical_examination.required'  => 'Physical examination findings are required.',
            'provisional_diagnosis.required' => 'Please select at least one provisional diagnosis.',
            'provisional_diagnosis.min'      => 'Please select at least one provisional diagnosis.',
            'confirmed_diagnosis.required'   => 'Please select at least one confirmed diagnosis.',
            'confirmed_diagnosis.min'        => 'Please select at least one confirmed diagnosis.',
        ]);

        DB::beginTransaction();
        try {
            $invRequired = $request->investigation_required === 'Yes';

            // Compile history
            $historyParts = array_filter([
                $request->presenting_complaints,
                $request->past_medical_history  ? "PMH: "     . $request->past_medical_history  : null,
                $request->past_surgical_history ? "PSH: "     . $request->past_surgical_history : null,
                $request->drug_history          ? "Drug Hx: " . $request->drug_history          : null,
                $request->allergy_history       ? "Allergy: " . $request->allergy_history       : null,
                $request->social_history        ? "Social: "  . $request->social_history        : null,
            ]);

            // Compile examination
            $examParts = array_filter([
                $request->general_examination ? "General: " . $request->general_examination : null,
                $request->physical_examination,
            ]);

            // Compile treatment notes
            $treatmentNotes = array_filter([
                $request->filled('procedures') ? "Procedures: " . implode(', ', $request->procedures) : null,
                $request->filled('treatment_types') ? "Treatment types: " . implode(', ', $request->treatment_types) : null,
                $request->filled('referral_to') ? "Referral to: {$request->referral_to} ({$request->referral_urgency}). Reason: {$request->referral_reason}" : null,
                $request->clinical_note,
            ]);

            // Create consultation
            $consultation = ClinicalConsultation::create([
                'encounter_id'           => $encounter->id,
                'doctor_id'              => Auth::id(),
                'presenting_complaints'  => implode("\n", $historyParts),
                'past_medical_history'   => $request->past_medical_history,
                'history_of_present_illness' => $request->history_of_present_illness ?? $request->past_medical_history,
                'physical_examination'   => implode("\n", $examParts),
                'clinical_note'          => implode("\n", $treatmentNotes),
                'investigation_required' => $invRequired,
                'investigation_note'     => $request->investigation_note,
                'status'                 => ClinicalConsultation::STATUS_IN_PROGRESS,
            ]);

            // Provisional diagnoses
            foreach ((array) $request->provisional_diagnosis as $diagnosisId) {
                if (!empty($diagnosisId)) {
                    ClinicalDiagnosis::create([
                        'clinical_consultation_id' => $consultation->id,
                        'icd_code_id'              => $diagnosisId,
                        'diagnosis_type'           => 'Provisional',
                    ]);
                }
            }

            // Confirmed diagnoses
            foreach ((array) $request->confirmed_diagnosis as $diagnosisId) {
                if (!empty($diagnosisId)) {
                    ClinicalDiagnosis::create([
                        'clinical_consultation_id' => $consultation->id,
                        'icd_code_id'              => $diagnosisId,
                        'diagnosis_type'           => 'Confirmed',
                    ]);
                }
            }

            // Investigations
            if ($invRequired) {
                if ($request->filled('lab_tests')) {
                    Investigation::create([
                        'clinical_consultation_id' => $consultation->id,
                        'type'         => 'Laboratory',
                        'category'     => 'General',
                        'tests'        => json_encode($request->lab_tests),
                        'notes'        => $request->investigation_note,
                        'status'       => 'Pending',
                        'requested_by' => Auth::id(),
                    ]);
                }
                if ($request->filled('radiology_tests')) {
                    Investigation::create([
                        'clinical_consultation_id' => $consultation->id,
                        'type'         => 'Radiology',
                        'category'     => 'General',
                        'tests'        => json_encode($request->radiology_tests),
                        'notes'        => $request->investigation_note,
                        'status'       => 'Pending',
                        'requested_by' => Auth::id(),
                    ]);
                }
                if ($request->filled('other_services')) {
                    Investigation::create([
                        'clinical_consultation_id' => $consultation->id,
                        'type'         => 'Other',
                        'category'     => 'General',
                        'tests'        => json_encode($request->other_services),
                        'notes'        => $request->investigation_note,
                        'status'       => 'Pending',
                        'requested_by' => Auth::id(),
                    ]);
                }
            }

            // Prescription from drug_items table (new redesigned form)
            // (Note: This is now primarily handled by the 'Send to Pharmacy' button in step 4,
            // but we keep this as a fallback if they submit the form without sending first)
            $drugItems = array_filter((array) $request->drug_items, fn($i) => !empty($i['drug_id'] ?? null));
            if (!empty($drugItems)) {
                // Only create if a prescription doesn't already exist for this consultation
                $existingPrescription = Prescription::where('clinical_consultation_id', $consultation->id)->first();
                
                if (!$existingPrescription) {
                    $prescriptionNumber = 'RX-' . now()->format('Ymd') . '-' . strtoupper(\Illuminate\Support\Str::random(6));
                    
                    $prescription = Prescription::create([
                        'clinical_consultation_id' => $consultation->id,
                        'prescription_number'      => $prescriptionNumber,
                        'prescribed_by'            => Auth::id(),
                        'status'                   => Prescription::STATUS_PENDING,
                        'prescription_date'        => now(),
                    ]);
                    
                    foreach ($drugItems as $item) {
                        $freq = (int) ($item['frequency'] ?? 3);
                        $dur  = (int) ($item['duration']  ?? 5);
                        PrescriptionItem::create([
                            'prescription_id'   => $prescription->id,
                            'drug_id'           => $item['drug_id'],
                            'dosage'            => $item['dosage']       ?? 'As directed',
                            'frequency'         => $freq,
                            'duration'          => $dur,
                            'quantity'          => $freq * $dur,
                            'instructions'      => $item['instructions'] ?? null,
                            'dispensing_status' => PrescriptionItem::STATUS_PENDING,
                        ]);
                    }
                }
            }

            // Update encounter status
            $encounter->update([
                'status' => Encounter::STATUS_IN_CONSULTATION,
            ]);
            
            // Clear the draft
            session()->forget('consultation_draft_' . $encounter->id);

            // Log the action
            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id' => Auth::id(),
                'action_type' => ActionType::CONSULTATION,
                'description' => 'Clinical consultation started by Dr. ' . Auth::user()->name,
                'action_time' => now(),
            ]);

            DB::commit();

            return redirect()->route('doctor.consultation.show', $consultation)
                ->with('success', 'Consultation created successfully. You can now add prescriptions and investigations.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to create consultation: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * View Consultation
     */
    public function showConsultation(ClinicalConsultation $consultation)
    {
        $consultation->load([
            'encounter.patient',
            'encounter.vitalSigns',
            'encounter.program',
            'doctor',
            'diagnoses.icdCode',
            'prescriptions.items.drug',
            'investigations',
            'procedures'
        ]);
        
        // Get drugs for prescription modal
        $drugs = Drug::orderBy('name')->get();
        
        // Get ICD codes
        $icdCodes = IcdCode::orderBy('code')->get();
        
        return view('doctor.consultation.show', compact('consultation', 'drugs', 'icdCodes'));
    }

    /**
     * Add Prescription to Consultation
     */
    public function addPrescription(Request $request, ClinicalConsultation $consultation)
    {
        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.drug_id' => 'required|exists:drugs,id',
            'items.*.dosage' => 'required|string',
            'items.*.frequency' => 'required|integer|min:1|max:12',
            'items.*.duration' => 'required|integer|min:1|max:365',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.instructions' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            // Create prescription
            $prescription = Prescription::create([
                'clinical_consultation_id' => $consultation->id,
                'prescribed_by' => Auth::id(),
                'status' => Prescription::STATUS_PENDING,
            ]);

            // Add prescription items
            foreach ($request->items as $item) {
                PrescriptionItem::create([
                    'prescription_id' => $prescription->id,
                    'drug_id' => $item['drug_id'],
                    'dosage' => $item['dosage'],
                    'frequency' => $item['frequency'],
                    'duration' => $item['duration'],
                    'quantity' => $item['quantity'],
                    'instructions' => $item['instructions'] ?? null,
                    'dispensing_status' => PrescriptionItem::STATUS_PENDING,
                ]);
            }

            // Log action
            EncounterAction::create([
                'encounter_id' => $consultation->encounter_id,
                'user_id' => Auth::id(),
                'action_type' => ActionType::PRESCRIPTION,
                'description' => 'Prescription added with ' . count($request->items) . ' item(s)',
                'action_time' => now(),
            ]);

            DB::commit();

            return back()->with('success', 'Prescription added successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to add prescription: ' . $e->getMessage());
        }
    }

    /**
     * Add Investigation to Consultation
     */
    public function addInvestigation(Request $request, ClinicalConsultation $consultation)
    {
        $request->validate([
            'type' => 'required|in:Laboratory,Radiology',
            'category' => 'required|string',
            'tests' => 'required|array|min:1',
            'notes' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            Investigation::create([
                'clinical_consultation_id' => $consultation->id,
                'type' => $request->type,
                'category' => $request->category,
                'tests' => json_encode($request->tests),
                'notes' => $request->notes,
                'status' => 'Pending',
                'requested_by' => Auth::id(),
            ]);

            // Update consultation
            $consultation->update(['investigation_required' => true]);

            // Log action
            EncounterAction::create([
                'encounter_id' => $consultation->encounter_id,
                'user_id' => Auth::id(),
                'action_type' => ActionType::INVESTIGATION,
                'description' => $request->type . ' investigation requested: ' . implode(', ', $request->tests),
                'action_time' => now(),
            ]);

            DB::commit();

            return back()->with('success', 'Investigation request added successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to add investigation: ' . $e->getMessage());
        }
    }

    /**
     * Complete Consultation
     */
    public function completeConsultation(Request $request, ClinicalConsultation $consultation)
    {
        $request->validate([
            'outcome' => 'required|in:Improved,Refer,Admit,Discharged,Follow-up',
            'follow_up_date' => 'nullable|date|after:today',
            'final_notes' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            // Update consultation status - keep in-progress if follow-up, otherwise complete
            $consultationStatus = $request->outcome === 'Follow-up' 
                ? ClinicalConsultation::STATUS_IN_PROGRESS 
                : ClinicalConsultation::STATUS_COMPLETED;
            
            $consultation->update([
                'status' => $consultationStatus,
                'clinical_note' => $consultation->clinical_note . "\n\n--- Final Notes ---\n" . $request->final_notes,
            ]);

            // Update encounter status based on outcome
            $encounterStatus = match($request->outcome) {
                'Discharged', 'Improved' => Encounter::STATUS_COMPLETED,
                'Admit' => Encounter::STATUS_ADMITTED,
                'Refer' => Encounter::STATUS_REFERRED,
                'Follow-up' => Encounter::STATUS_FOLLOW_UP,
                default => Encounter::STATUS_COMPLETED,
            };

            $consultation->encounter->update([
                'status' => $encounterStatus,
                'outcome' => $request->outcome,
                'follow_up_date' => $request->follow_up_date,
            ]);

            // Log action
            EncounterAction::create([
                'encounter_id' => $consultation->encounter_id,
                'user_id' => Auth::id(),
                'action_type' => ActionType::DISCHARGE,
                'description' => 'Consultation completed. Outcome: ' . $request->outcome,
                'action_time' => now(),
            ]);

            DB::commit();

            return redirect()->route('doctor.dashboard')
                ->with('success', 'Consultation completed successfully. Outcome: ' . $request->outcome);

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to complete consultation: ' . $e->getMessage());
        }
    }

    /**
     * Resume a completed consultation (for follow-up patients)
     */
    public function resumeConsultation(Request $request, ClinicalConsultation $consultation)
    {
        DB::beginTransaction();
        try {
            // Update consultation status from completed to in-progress
            $consultation->update([
                'status' => ClinicalConsultation::STATUS_IN_PROGRESS,
            ]);

            // Keep encounter status as follow_up - don't change it
            // This ensures the patient remains in the follow-up section

            // Log action
            EncounterAction::create([
                'encounter_id' => $consultation->encounter_id,
                'user_id' => Auth::id(),
                'action_type' => ActionType::CONSULTATION,
                'description' => 'Consultation resumed from follow-up.',
                'action_time' => now(),
            ]);

            DB::commit();

            return redirect()->route('doctor.consultation.start', $consultation->encounter)
                ->with('success', 'Consultation resumed successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to resume consultation: ' . $e->getMessage());
        }
    }

    /**
     * Mark an encounter in the doctor queue as No Show (Cancelled).
     */
    public function markNoShow(Request $request, Encounter $encounter)
    {
        $facilityId = Auth::user()->facility_id;
        if ((int) $encounter->facility_id !== (int) $facilityId) {
            abort(403, 'Encounter not found for your facility.');
        }

        $allowedTabs = ['triaged', 'inConsultation', 'awaitingLab', 'awaitingPharmacy', 'admitted', 'referred', 'rejected', 'followUp', 'completedToday', 'noShow'];
        $returnTab = in_array($request->input('return_tab'), $allowedTabs, true) ? $request->input('return_tab') : 'triaged';

        if ($encounter->facilityClaim) {
            return redirect()->route('doctor.queue', ['tab' => $returnTab])
                ->with('error', 'Cannot mark as No Show: A claim has already been raised for this encounter.');
        }

        if ($encounter->status === Encounter::STATUS_COMPLETED) {
            return redirect()->route('doctor.queue', ['tab' => $returnTab])
                ->with('error', 'Cannot mark a completed encounter as No Show.');
        }

        DB::beginTransaction();
        try {
            $encounter->update([
                'status'  => Encounter::STATUS_CANCELLED,
                'outcome' => 'No Show',
            ]);

            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => Auth::id(),
                'action_type'  => ActionType::CONSULTATION,
                'description'  => 'Patient marked as No Show by Dr. ' . Auth::user()->name . '.',
                'action_time'  => now(),
            ]);

            DB::commit();

            return redirect()->route('doctor.queue', ['tab' => $returnTab])
                ->with('success', 'Patient marked as No Show and moved to the No Show tab.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('doctor.queue', ['tab' => $returnTab])
                ->with('error', 'Failed to mark as No Show: ' . $e->getMessage());
        }
    }

    /**
     * Restore a No Show encounter back to the active queue.
     */
    public function restoreNoShow(Request $request, Encounter $encounter)
    {
        $facilityId = Auth::user()->facility_id;
        if ((int) $encounter->facility_id !== (int) $facilityId) {
            abort(403, 'Encounter not found for your facility.');
        }

        if ($encounter->facilityClaim) {
            return redirect()->route('doctor.queue', ['tab' => 'noShow'])
                ->with('error', 'Cannot restore: A claim has already been raised for this encounter.');
        }

        if ($encounter->status !== Encounter::STATUS_CANCELLED || $encounter->outcome !== 'No Show') {
            return redirect()->route('doctor.queue', ['tab' => 'noShow'])
                ->with('error', 'This encounter is not marked as No Show.');
        }

        $hasOpenConsultation = $encounter->consultations()
            ->whereNotIn('status', [ClinicalConsultation::STATUS_COMPLETED])
            ->exists();
        $restoredStatus = $hasOpenConsultation
            ? Encounter::STATUS_IN_CONSULTATION
            : Encounter::STATUS_TRIAGED;

        DB::beginTransaction();
        try {
            $encounter->update([
                'status'  => $restoredStatus,
                'outcome' => null,
            ]);

            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => Auth::id(),
                'action_type'  => ActionType::CONSULTATION,
                'description'  => 'No Show encounter restored to ' . $restoredStatus . ' by Dr. ' . Auth::user()->name . '.',
                'action_time'  => now(),
            ]);

            DB::commit();

            return redirect()->route('doctor.queue', ['tab' => 'noShow'])
                ->with('success', 'Encounter restored back to the active queue.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('doctor.queue', ['tab' => 'noShow'])
                ->with('error', 'Failed to restore No Show encounter: ' . $e->getMessage());
        }
    }

    /**
     * Restore a completed encounter to in-progress status
     * Only allowed if no claim has been raised on the encounter
     */
    public function restoreEncounter(Request $request, Encounter $encounter)
    {
        // Check if a claim has been raised for this encounter
        if ($encounter->facilityClaim) {
            return back()->with('error', 'Cannot restore: A claim has already been raised for this encounter.');
        }

        DB::beginTransaction();
        try {
            // Update encounter status to in-progress
            $encounter->update([
                'status' => Encounter::STATUS_IN_PROGRESS,
            ]);

            // Also update consultation status to in-progress if it exists
            $consultation = $encounter->consultations->first();
            if ($consultation) {
                $consultation->update([
                    'status' => ClinicalConsultation::STATUS_IN_PROGRESS,
                ]);
            }

            // Log action
            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id' => Auth::id(),
                'action_type' => ActionType::CONSULTATION,
                'description' => 'Encounter restored to in-progress status for continued consultation.',
                'action_time' => now(),
            ]);

            DB::commit();

            return redirect()->route('doctor.consultation.start', $encounter)
                ->with('success', 'Encounter restored successfully. You can now continue the consultation.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to restore encounter: ' . $e->getMessage());
        }
    }

    /**
     * Recall a pending patient referral so the doctor can continue consultation.
     */
    public function recallReferral(Request $request, Encounter $encounter)
    {
        // Find the pending patient-level referral
        $referral = DB::table('service_referrals')
            ->where('encounter_id', $encounter->id)
            ->where('referral_type', 'patient')
            ->whereNull('service_item_id')
            ->where('status', 'pending')
            ->first();

        if (!$referral) {
            return back()->with('error', 'No pending referral found to recall.');
        }

        // Check if a claim has already been raised for this encounter
        if ($encounter->facilityClaim) {
            return back()->with('error', 'Cannot recall: A claim has already been raised for this encounter.');
        }

        DB::beginTransaction();
        try {
            // Cancel the pending referral
            DB::table('service_referrals')->where('id', $referral->id)->update([
                'status'     => 'cancelled',
                'updated_at' => now(),
            ]);

            // Return the encounter to in-consultation
            $encounter->update([
                'status'  => Encounter::STATUS_IN_CONSULTATION,
                'outcome' => null,
            ]);

            // Re-open the consultation so the doctor can continue
            $consultation = $encounter->consultations->first();
            if ($consultation) {
                $consultation->update([
                    'status' => ClinicalConsultation::STATUS_IN_PROGRESS,
                ]);
            }

            // Log the action
            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => Auth::id(),
                'action_type'  => ActionType::CONSULTATION,
                'description'  => 'Referral recalled and consultation resumed.',
                'action_time'  => now(),
            ]);

            DB::commit();

            return redirect()->route('doctor.consultation.start', $encounter)
                ->with('success', 'Referral recalled. You can now continue the consultation.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to recall referral: ' . $e->getMessage());
        }
    }

    /**
     * Resume a rejected referral encounter so the doctor can continue/edit consultation details.
     */
    public function resumeRejectedReferral(Request $request, Encounter $encounter)
    {
        $facilityId = Auth::user()->facility_id;
        if ((int) $encounter->facility_id !== (int) $facilityId) {
            abort(403, 'Encounter not found for your facility.');
        }

        // Find the rejected referral if exists
        $referral = DB::table('service_referrals')
            ->where('encounter_id', $encounter->id)
            ->where('referral_type', 'patient')
            ->whereNull('service_item_id')
            ->where(function($q) {
                $q->where('status', 'rejected')->orWhere('approval_status', 'rejected');
            })
            ->first();

        // Check if a claim has already been raised for this encounter
        if ($encounter->facilityClaim) {
            return back()->with('error', 'Cannot resume: A claim has already been raised for this encounter.');
        }

        DB::beginTransaction();
        try {
            // Update encounter status to IN_CONSULTATION and reset outcome
            $encounter->update([
                'status'  => Encounter::STATUS_IN_CONSULTATION,
                'outcome' => null,
            ]);

            // Re-open the consultation so the doctor can edit/continue
            $consultation = $encounter->consultations->first();
            if ($consultation) {
                $consultation->update([
                    'status' => ClinicalConsultation::STATUS_IN_PROGRESS,
                ]);
            } else {
                ClinicalConsultation::create([
                    'encounter_id' => $encounter->id,
                    'doctor_id'    => Auth::id(),
                    'status'       => ClinicalConsultation::STATUS_IN_PROGRESS,
                ]);
            }

            // Log the action
            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => Auth::id(),
                'action_type'  => ActionType::CONSULTATION,
                'description'  => 'Rejected referral resumed for consultation continuation by Dr. ' . Auth::user()->name . ($referral && $referral->rejection_reason ? ' (Rejection Reason: ' . Str::limit($referral->rejection_reason, 100) . ')' : ''),
                'action_time'  => now(),
            ]);

            DB::commit();

            $msg = 'Referral was rejected' . ($referral && $referral->rejection_reason ? ': "' . $referral->rejection_reason . '"' : '') . '. Consultation resumed. You can now edit assessment, diagnoses, treatments, or re-refer.';

            return redirect()->route('doctor.consultation.start', $encounter)
                ->with('warning', $msg);

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to resume consultation: ' . $e->getMessage());
        }
    }

    /**
     * Consultation History
     */
    public function consultationHistory(Request $request)
    {
        $user = Auth::user();
        $facilityId = $user->facility_id;

        $query = ClinicalConsultation::with(['encounter.patient', 'doctor', 'diagnoses.icdCode'])
            ->whereHas('encounter', function($q) use ($facilityId) {
                $q->where('facility_id', $facilityId);
            });

        // Filter by date range
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Search patient
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('encounter.patient', function($q) use ($search) {
                $q->search($search);
            });
        }

        $consultations = $query->latest()->paginate(20);

        return view('doctor.consultation.history', compact('consultations'));
    }

    /**
     * Patient Search - Search patients by name, ID, file number
     */
    public function patientSearch(Request $request)
    {
        $query = $request->get('q');
        $patients = collect();

        if ($query && strlen($query) >= 2) {
            $patients = Patient::search($query)
                ->with(['beneficiary', 'spouse.beneficiary', 'child.beneficiary'])
                ->limit(100)
                ->get();
            $patients = $patients->filter(fn ($patient) => $patient->isEligibleForServices())->take(30)->values();
        }

        return view('doctor.patient.search', compact('patients', 'query'));
    }

    /**
     * Patient Dashboard - Full rich record for a patient
     */
    public function patientDashboard(Patient $patient)
    {
        // No need to load beneficiary - Patient has unified accessors

        $encounters = Encounter::with([
            'consultations.doctor',
            'consultations.diagnoses.icdCode',
            'consultations.prescriptions.items.drug',
            'consultations.investigations',
            'vitalSigns',
            'program',
            'serviceOrders.items.serviceItem.serviceType',
            'serviceOrders.items.latestResult.reportedBy',
        ])
        ->where('patient_id', $patient->id)
        ->latest('visit_date')
        ->get();

        // Aggregate data across all encounters
        $allConsultations = $encounters->flatMap(fn($e) => $e->consultations);
        $allVitals        = $encounters->flatMap(fn($e) => $e->vitalSigns)->sortByDesc('created_at');
        $allPrescriptions = $allConsultations->flatMap(fn($c) => $c->prescriptions->load('items.drug'));
        $allDiagnoses     = $allConsultations->flatMap(fn($c) => $c->diagnoses->load('icdCode'));
        $allServiceOrders = $encounters->flatMap(fn($e) => $e->serviceOrders);

        // Active vs history
        $activeConsultations  = $allConsultations->where('status', ClinicalConsultation::STATUS_IN_PROGRESS);
        $pastConsultations    = $allConsultations->where('status', ClinicalConsultation::STATUS_COMPLETED)->sortByDesc('created_at');
        $activePrescriptions  = $allPrescriptions->whereIn('status', [Prescription::STATUS_PENDING, Prescription::STATUS_PARTIAL]);
        $dispensedPrescriptions = $allPrescriptions->where('status', Prescription::STATUS_DISPENSED)->sortByDesc('created_at');
        $pendingOrders        = $allServiceOrders->where('status', 'pending');
        $completedOrders      = $allServiceOrders->where('status', 'completed')->sortByDesc('updated_at');

        // Stats
        $stats = [
            'total_visits'       => $encounters->count(),
            'last_visit'         => $encounters->first()?->visit_date,
            'active_rx'          => $activePrescriptions->count(),
            'pending_lab'        => $pendingOrders->count(),
            'total_diagnoses'    => $allDiagnoses->unique('icd_code_id')->count(),
            'follow_up'          => $encounters->whereNotNull('follow_up_date')->sortByDesc('follow_up_date')->first()?->follow_up_date,
        ];

        return view('doctor.patient.dashboard', compact(
            'patient',
            'encounters',
            'allConsultations',
            'allVitals',
            'allPrescriptions',
            'allDiagnoses',
            'allServiceOrders',
            'activeConsultations',
            'pastConsultations',
            'activePrescriptions',
            'dispensedPrescriptions',
            'pendingOrders',
            'completedOrders',
            'stats'
        ));
    }

    /**
     * Patient History - View all encounters for a patient
     */
    public function patientHistory($patientId)
    {
        $encounters = Encounter::with([
            'patient',
            'consultations.diagnoses.icdCode',
            'consultations.prescriptions.items.drug',
            'consultations.doctor',
            'vitalSigns',
            'program'
        ])
        ->where('patient_id', $patientId)
        ->latest()
        ->paginate(10);

        $patient = $encounters->first()?->patient;

        return view('doctor.patient.history', compact('encounters', 'patient'));
    }

    /**
     * Doctor Reports
     */
    public function reports(Request $request)
    {
        $user = Auth::user();
        $facilityId = $user->facility_id;
        $startDate = \Carbon\Carbon::parse($request->get('start_date', today()->startOfMonth()->format('Y-m-d')));
        $endDate = \Carbon\Carbon::parse($request->get('end_date', today()->format('Y-m-d')));
        $range = [$startDate->format('Y-m-d') . ' 00:00:00', $endDate->format('Y-m-d') . ' 23:59:59'];

        // Total consultations
        $totalConsultations = ClinicalConsultation::when($facilityId, function($query) use ($facilityId) {
                $query->whereHas('encounter', function($q) use ($facilityId) {
                    $q->where('facility_id', $facilityId);
                });
            })
            ->whereBetween('clinical_consultations.created_at', $range)
            ->count();

        // By outcome
        $byOutcome = Encounter::when($facilityId, fn($q) => $q->where('encounters.facility_id', $facilityId))
            ->whereHas('consultations')
            ->whereBetween('encounters.updated_at', $range)
            ->whereNotNull('encounters.outcome')
            ->selectRaw('encounters.outcome, count(*) as count')
            ->groupBy('encounters.outcome')
            ->pluck('count', 'outcome')
            ->toArray();

        // Top diagnoses
        $topDiagnoses = ClinicalDiagnosis::when($facilityId, function($query) use ($facilityId) {
                $query->whereHas('consultation.encounter', function($q) use ($facilityId) {
                    $q->where('facility_id', $facilityId);
                });
            })
            ->whereBetween('clinical_diagnoses.created_at', $range)
            ->selectRaw('clinical_diagnoses.icd_code_id, count(*) as count')
            ->groupBy('clinical_diagnoses.icd_code_id')
            ->orderByDesc('count')
            ->take(10)
            ->with('icdCode')
            ->get();

        // By doctor
        $byDoctor = ClinicalConsultation::when($facilityId, function($query) use ($facilityId) {
                $query->whereHas('encounter', function($q) use ($facilityId) {
                    $q->where('facility_id', $facilityId);
                });
            })
            ->whereBetween('clinical_consultations.created_at', $range)
            ->join('users', 'clinical_consultations.doctor_id', '=', 'users.id')
            ->selectRaw('users.name, count(*) as consultation_count')
            ->groupBy('users.id', 'users.name')
            ->get();

        // Daily breakdown
        $dailyBreakdown = ClinicalConsultation::when($facilityId, function($query) use ($facilityId) {
                $query->whereHas('encounter', function($q) use ($facilityId) {
                    $q->where('facility_id', $facilityId);
                });
            })
            ->whereBetween('clinical_consultations.created_at', $range)
            ->selectRaw('DATE(clinical_consultations.created_at) as date, count(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return view('doctor.reports', compact(
            'startDate',
            'endDate',
            'totalConsultations',
            'byOutcome',
            'byDoctor',
            'topDiagnoses',
            'dailyBreakdown'
        ));
    }

    /**
     * Send selected services to lab / service dept.
     *
     * Design:
     *  - service_orders.facility_id = the facility that PERFORMS the service (destination).
     *  - One service_order per (encounter_id, facility_id) — upsert, never duplicate.
     *  - Local items  → upserted into current-facility's service_order.
     *  - Referred items → service_order for referral facility created at confirmServiceReferral.
     *  - service_order_items → skipped if (service_order_id, service_item_id) already exists.
     */
    public function sendToLab(Request $request, Encounter $encounter)
    {
        $request->validate([
            'services'   => 'required|array|min:1',
            'services.*' => 'required|string',
        ]);

        $facilityId = Auth::user()->facility_id ?? $encounter->facility_id;

        // Parse services — format: "ServiceName::uuid" (preferred) or "ServiceName" (legacy)
        // Key by UUID so duplicate-named items (e.g. two "Urinalysis") stay separate
        $explicitUuids  = [];  // uuid => name
        $nameOnlyItems  = [];  // plain names without uuid

        foreach ($request->services as $service) {
            if (str_contains($service, '::')) {
                [$name, $uuid] = explode('::', $service, 2);
                $explicitUuids[$uuid] = trim($name);
            } else {
                $nameOnlyItems[] = trim($service);
            }
        }
        $nameOnlyItems = array_filter(array_unique($nameOnlyItems));

        // Resolve items — keyed by UUID for uniqueness
        $labCategoryIds = ServiceCategory::where(function ($q) {
                $q->where('name', 'like', '%aborator%')
                  ->orWhere('name', 'like', '%Laboratory%')
                  ->orWhere('name', 'like', '%AEMATOLOG%')
                  ->orWhere('name', 'like', '%HAEMATOLOGY%')
                  ->orWhere('name', 'like', '%BLOOD%');
            })->pluck('id')->toArray();

        // 1. Resolve by explicit UUID (exact — supports multiple same-named items)
        $items = collect(); // keyed by service_item.id
        if (!empty($explicitUuids)) {
            DB::table('service_items')
                ->whereIn('id', array_keys($explicitUuids))
                ->get(['id', 'name'])
                ->each(fn($row) => $items->put($row->id, $row));
        }

        // 2. Resolve name-only items with lab-category preference
        if (!empty($nameOnlyItems)) {
            $byName = collect(); // temp: name => best item
            DB::table('service_items')
                ->whereIn('name', $nameOnlyItems)
                ->join('service_types', 'service_items.service_type_id', '=', 'service_types.id')
                ->get(['service_items.id', 'service_items.name', 'service_types.service_category_id'])
                ->each(function ($row) use (&$byName, $labCategoryIds) {
                    if (!$byName->has($row->name)) {
                        $byName->put($row->name, $row);
                    } else {
                        $existing = $byName->get($row->name);
                        if (in_array($row->service_category_id, $labCategoryIds)
                            && !in_array($existing->service_category_id, $labCategoryIds)) {
                            $byName->put($row->name, $row);
                        }
                    }
                });
            $byName->each(fn($row) => $items->put($row->id, $row));
        }

        // Build $names list (used downstream for referral checks etc.)
        $names = $items->pluck('name')->toArray();

        $localItems    = [];
        $needsReferral = [];

        foreach ($items as $item) {

            $atFacility = DB::table('facility_services')
                ->where('facility_id', $facilityId)
                ->where('service_item_id', $item->id)
                ->where('is_available', 1)
                ->exists();

            if ($atFacility) {
                $localItems[] = $item;
            } else {
                // Other facilities that offer this service?
                $otherFacilities = DB::table('facility_services')
                    ->join('facilities', 'facility_services.facility_id', '=', 'facilities.id')
                    ->where('facility_services.service_item_id', $item->id)
                    ->where('facility_services.is_available', 1)
                    ->select('facilities.id', 'facilities.name', 'facilities.lga', 'facilities.type')
                    ->orderBy('facilities.name')
                    ->get();

                if ($otherFacilities->isEmpty()) {
                    // No facility offers it — still handle locally
                    $localItems[] = $item;
                } else {
                    $existingRef = DB::table('service_referrals')
                        ->where('encounter_id', $encounter->id)
                        ->where('service_item_id', $item->id)
                        ->select('id', 'to_facility_id', 'status', 'reason')
                        ->first();

                    $needsReferral[] = [
                        'id'               => $item->id,
                        'name'             => $item->name,
                        'facilities'       => $otherFacilities,
                        'existing_referral' => $existingRef ? [
                            'to_facility_id' => $existingRef->to_facility_id,
                            'status'         => $existingRef->status,
                            'reason'         => $existingRef->reason,
                        ] : null,
                    ];
                }
            }
        }

        $orderSummary = null;

        if (!empty($localItems)) {
            DB::beginTransaction();
            try {
                // Upsert: one service_order per (encounter, facility)
                $order = ServiceOrder::firstOrCreate(
                    ['encounter_id' => $encounter->id, 'facility_id'  => $facilityId],
                    [
                        'patient_id'   => $encounter->patient_id,
                        'ordered_by'   => Auth::id(),
                        'order_number' => 'SO-' . now()->format('Ymd') . '-' . strtoupper(substr(uniqid(), -6)),
                        'status'       => 'pending',
                    ]
                );

                // Reopen if previously cancelled
                if ($order->status === 'cancelled') {
                    $order->update(['status' => 'pending']);
                }

                $newlyAdded = 0;
                foreach ($localItems as $item) {
                    $alreadyExists = DB::table('service_order_items')
                        ->where('service_order_id', $order->id)
                        ->where('service_item_id', $item->id)
                        ->exists();

                    if (!$alreadyExists) {
                        ServiceOrderItem::create([
                            'service_order_id'        => $order->id,
                            'service_item_id'         => $item->id,
                            'authorization_code'      => 'AUTH' . now()->format('Ymd') . rand(1000, 9999),
                            'authorization_expires_at'=> now()->addDays(30),
                            'status'                  => 'pending',
                        ]);
                        $newlyAdded++;
                    }
                }

                // Create Investigation record — ONE per service so each can be independently deleted
                // Ensure consultation exists for clinical_consultation_id
                $consultation = ClinicalConsultation::firstOrCreate(
                    ['encounter_id' => $encounter->id],
                    [
                        'doctor_id' => Auth::id(),
                        'status'    => ClinicalConsultation::STATUS_IN_PROGRESS,
                    ]
                );
                
                // Create one investigation per service to allow independent deletion
                foreach ($localItems as $item) {
                    Investigation::create([
                        'encounter_id'             => $encounter->id,
                        'clinical_consultation_id' => $consultation->id,
                        'patient_id'               => $encounter->patient_id,
                        'facility_id'              => $facilityId,
                        'ordered_by'               => Auth::id(),
                        'requested_by'             => Auth::id(),
                        'type'                     => 'Service Order',
                        'category'                 => 'General',
                        'tests'                    => json_encode([$item->name]),
                        'status'                   => 'Pending',
                    ]);
                }

                if ($newlyAdded > 0) {
                    EncounterAction::create([
                        'encounter_id' => $encounter->id,
                        'user_id'      => Auth::id(),
                        'action_type'  => ActionType::INVESTIGATION,
                        'description'  => $newlyAdded . ' service(s) added to order ' . $order->order_number . '.',
                        'action_time'  => now(),
                    ]);
                }

                DB::commit();
                $orderSummary = [
                    'order_number' => $order->order_number,
                    'added'        => $newlyAdded,
                    'total_local'  => count($localItems),
                ];
            } catch (\Exception $e) {
                DB::rollBack();
                return response()->json(['error' => 'Failed to create service order: ' . $e->getMessage()], 500);
            }
        }

        return response()->json([
            'success'        => true,
            'order_created'  => $orderSummary,
            'needs_referral' => $needsReferral,
            'show_choice'    => true,
            'message'        => 'Services sent to lab successfully. What would you like to do next?',
        ]);
    }

    /**
     * Confirm service referrals.
     *
     * For each referral:
     *  1. Upsert service_referral record.
     *  2. Upsert service_order for the referral facility (facility_id = to_facility_id).
     *  3. Add service_order_item to that order if not already present.
     */
    public function confirmServiceReferral(Request $request, Encounter $encounter)
    {
        $request->validate([
            'referrals'                    => 'required|array|min:1',
            'referrals.*.service_item_id'  => 'required|string',
            'referrals.*.to_facility_id'   => 'required|string|exists:facilities,id',
            'referrals.*.reason'           => 'nullable|string',
        ]);

        $fromFacilityId = Auth::user()->facility_id ?? $encounter->facility_id;
        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::beginTransaction();
        try {
            foreach ($request->referrals as $ref) {
                $toFacilityId  = $ref['to_facility_id'];
                $serviceItemId = $ref['service_item_id'];
                $reason        = $ref['reason'] ?? 'Doctor referral for investigation';

                // ── 1. Upsert service_referral ──────────────────────────────
                $existingRef = DB::table('service_referrals')
                    ->where('encounter_id', $encounter->id)
                    ->where('service_item_id', $serviceItemId)
                    ->first();

                if ($existingRef) {
                    if ($existingRef->status === 'pending') {
                        DB::table('service_referrals')
                            ->where('id', $existingRef->id)
                            ->update([
                                'to_facility_id' => $toFacilityId,
                                'reason'         => $reason,
                                'updated_at'     => now(),
                            ]);
                        $updated++;
                    } else {
                        $skipped++;
                        continue; // Non-pending referral — skip order creation too
                    }
                } else {
                    ServiceReferral::create([
                        'encounter_id'     => $encounter->id,
                        'from_facility_id' => $fromFacilityId,
                        'to_facility_id'   => $toFacilityId,
                        'referral_type'    => 'service',
                        'service_item_id'  => $serviceItemId,
                        'reason'           => $reason,
                        'status'           => 'pending',
                    ]);
                    $created++;
                }

                // ── 2. Upsert service_order for the referral facility ───────
                $refOrder = ServiceOrder::firstOrCreate(
                    ['encounter_id' => $encounter->id, 'facility_id' => $toFacilityId],
                    [
                        'patient_id'   => $encounter->patient_id,
                        'ordered_by'   => Auth::id(),
                        'order_number' => 'SO-' . now()->format('Ymd') . '-' . strtoupper(substr(uniqid(), -6)),
                        'status'       => 'pending',
                    ]
                );

                if ($refOrder->status === 'cancelled') {
                    $refOrder->update(['status' => 'pending']);
                }

                // ── 3. Add service_order_item if not already there ──────────
                $itemExists = DB::table('service_order_items')
                    ->where('service_order_id', $refOrder->id)
                    ->where('service_item_id', $serviceItemId)
                    ->exists();

                if (!$itemExists) {
                    ServiceOrderItem::create([
                        'service_order_id'        => $refOrder->id,
                        'service_item_id'         => $serviceItemId,
                        'authorization_code'      => 'AUTH' . now()->format('Ymd') . rand(1000, 9999),
                        'authorization_expires_at'=> now()->addDays(30),
                        'status'                  => 'pending',
                    ]);
                }
            }

            if ($created + $updated > 0) {
                EncounterAction::create([
                    'encounter_id' => $encounter->id,
                    'user_id'      => Auth::id(),
                    'action_type'  => ActionType::REFERRAL,
                    'description'  => ($created + $updated) . ' service referral(s) confirmed.',
                    'action_time'  => now(),
                ]);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to save referrals: ' . $e->getMessage()], 500);
        }

        $msg = [];
        if ($created) $msg[] = "$created created";
        if ($updated) $msg[] = "$updated updated";
        if ($skipped) $msg[] = "$skipped skipped (non-pending)";

        return response()->json([
            'success' => true,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'message' => implode(', ', $msg),
        ]);
    }

    /**
     * Return current service order + referral status for an encounter (for status monitoring panel).
     */
    public function serviceOrderStatus(Encounter $encounter)
    {
        // Get unified list of services - each service appears only once
        // Priority: Referral > Order (if both exist, show as referral)
        $services = DB::table('service_items')
            ->leftJoin('service_order_items', function($join) use ($encounter) {
                $join->on('service_items.id', '=', 'service_order_items.service_item_id')
                     ->whereExists(function($query) use ($encounter) {
                         $query->select(DB::raw(1))
                               ->from('service_orders')
                               ->where('service_orders.encounter_id', $encounter->id)
                               ->where('service_orders.id', '=', DB::raw('service_order_items.service_order_id'));
                     });
            })
            ->leftJoin('service_referrals', function($join) use ($encounter) {
                $join->on('service_items.id', '=', 'service_referrals.service_item_id')
                     ->where('service_referrals.encounter_id', $encounter->id);
            })
            ->leftJoin('facilities as to_f', 'service_referrals.to_facility_id', '=', 'to_f.id')
            ->leftJoin('service_orders', function($join) use ($encounter) {
                $join->on('service_orders.id', '=', 'service_order_items.service_order_id')
                     ->where('service_orders.encounter_id', $encounter->id);
            })
            ->leftJoin('facilities as order_f', 'service_orders.facility_id', '=', 'order_f.id')
            ->select(
                'service_items.id as service_item_id',
                'service_items.name',
                DB::raw('
                    CASE 
                        WHEN service_referrals.id IS NOT NULL THEN service_referrals.status
                        WHEN service_order_items.id IS NOT NULL THEN service_order_items.status
                        ELSE NULL
                    END as status
                '),
                DB::raw('
                    CASE 
                        WHEN service_referrals.id IS NOT NULL THEN "referral"
                        WHEN service_order_items.id IS NOT NULL THEN "order"
                        ELSE NULL
                    END as type
                '),
                'service_referrals.id as referral_id',
                'service_order_items.id as order_item_id',
                'to_f.name as referral_facility',
                'order_f.name as order_facility',
                'service_orders.order_number',
                'service_referrals.created_at as referral_created_at',
                'service_order_items.created_at as order_created_at'
            )
            ->where(function($query) {
                $query->whereNotNull('service_order_items.id')
                      ->orWhereNotNull('service_referrals.id');
            })
            ->orderByRaw('
                CASE 
                    WHEN service_referrals.created_at IS NOT NULL THEN service_referrals.created_at
                    ELSE service_order_items.created_at
                END DESC
            ')
            ->get();

        return response()->json(['services' => $services]);
    }

    /**
     * Remove a single service_order_item by service name for this encounter.
     * Deletes the item from whichever pending order it belongs to.
     * If the order has no remaining items after removal, the order is also deleted.
     */
    public function removeServiceOrderItem(Request $request, Encounter $encounter)
    {
        $request->validate(['service_name' => 'required|string']);

        $serviceItem = DB::table('service_items')
            ->where('name', $request->service_name)
            ->first();

        if (!$serviceItem) {
            return response()->json(['error' => 'Service not found.'], 404);
        }

        // Find the order for this encounter that contains this item (regardless of status)
        $orderItem = DB::table('service_order_items')
            ->join('service_orders', 'service_order_items.service_order_id', '=', 'service_orders.id')
            ->where('service_orders.encounter_id', $encounter->id)
            ->where('service_order_items.service_item_id', $serviceItem->id)
            ->select('service_order_items.id as item_id', 'service_orders.id as order_id')
            ->first();

        DB::beginTransaction();
        try {
            // Delete the order item if it exists
            if ($orderItem) {
                ServiceOrderItem::where('id', $orderItem->item_id)->delete();

                // Delete the parent order if it now has no items left
                $remaining = DB::table('service_order_items')
                    ->where('service_order_id', $orderItem->order_id)
                    ->count();

                if ($remaining === 0) {
                    ServiceOrder::where('id', $orderItem->order_id)->delete();
                }
            }

            // Always delete any pending referral for this service on this encounter
            DB::table('service_referrals')
                ->where('encounter_id', $encounter->id)
                ->where('service_item_id', $serviceItem->id)
                ->where('status', 'pending')
                ->delete();

            // Delete the first pending Investigation for this service on this encounter
            // Each investigation now stores ONE service per record, so we delete just one
            $investigation = DB::table('investigations')
                ->where('encounter_id', $encounter->id)
                ->where('status', 'Pending')
                ->whereRaw('JSON_CONTAINS(tests, ?)', [json_encode($request->service_name)])
                ->orderBy('created_at')
                ->first();
            
            if ($investigation) {
                DB::table('investigations')->where('id', $investigation->id)->delete();
            }

            DB::commit();

            // Also remove from session draft so the list item no longer shows as pre-checked
            $this->_removeServicesFromDraft($encounter->id, [$request->service_name]);

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to remove item: ' . $e->getMessage()], 500);
        }
    }

    /**
     * View lab results for a service order
     */
    public function viewLabResults(ServiceOrder $order): \Illuminate\View\View
    {
        // Load order with all necessary relationships
        $order->load([
            'encounter.patient',
            'encounter.vitalSigns',
            'encounter.consultations.doctor',
            'encounter.consultations.diagnoses',
            'orderedBy',
            'items.serviceItem.serviceType.serviceCategory',
            'items.serviceResults.reportedBy'
        ]);

        // Doctors can view lab results from any facility (inter-hospital consultation)
        // No facility restriction - doctors may need to review results from other hospitals

        return view('doctor.lab-results.view', compact('order'));
    }

    /**
     * Recall (cancel) a pending service order — cancels the order, its items, and any pending referrals.
     */
    public function recallServiceOrder(Request $request, Encounter $encounter, ServiceOrder $order)
    {
        if ($order->encounter_id !== $encounter->id) {
            return response()->json(['error' => 'Order does not belong to this encounter.'], 403);
        }

        if ($order->status !== 'pending') {
            return response()->json(['error' => 'Only pending orders can be recalled. This order is already ' . $order->status . '.'], 422);
        }

        $orderNumber = $order->order_number; // capture before delete

        DB::beginTransaction();
        try {
            // Collect service_item_ids before deleting items
            $itemIds = DB::table('service_order_items')
                ->where('service_order_id', $order->id)
                ->pluck('service_item_id');

            // Delete order items
            ServiceOrderItem::where('service_order_id', $order->id)->delete();

            // Delete the order itself
            $order->delete();

            // Delete pending referrals linked to the same service items for this encounter
            if ($itemIds->isNotEmpty()) {
                DB::table('service_referrals')
                    ->where('encounter_id', $encounter->id)
                    ->where('status', 'pending')
                    ->whereIn('service_item_id', $itemIds)
                    ->delete();
            }

            // Log the action
            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => Auth::id(),
                'action_type'  => ActionType::INVESTIGATION,
                'description'  => 'Service order ' . $orderNumber . ' recalled and deleted by doctor.',
                'action_time'  => now(),
            ]);

            // Also purge all items of this order from the session draft
            $itemNames = DB::table('service_items')
                ->whereIn('id', $itemIds)
                ->pluck('name')
                ->toArray();
            $this->_removeServicesFromDraft($encounter->id, $itemNames);

            DB::commit();
            return response()->json(['success' => true, 'message' => 'Order ' . $orderNumber . ' recalled and deleted.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to recall order: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Remove given service names from the consultation session draft
     * (clears pre-selection of lab_tests / radiology_tests / other_services).
     */
    private function _removeServicesFromDraft(string $encounterId, array $names): void
    {
        if (empty($names)) return;
        $key   = 'consultation_draft_' . $encounterId;
        $draft = session($key, []);
        foreach (['lab_tests', 'radiology_tests', 'other_services'] as $field) {
            if (!empty($draft[$field])) {
                $draft[$field] = array_values(array_filter(
                    $draft[$field],
                    fn($s) => !in_array($s, $names)
                ));
            }
        }
        session([$key => $draft]);
    }
}
