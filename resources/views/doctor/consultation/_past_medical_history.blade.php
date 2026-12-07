@if($pastEncounters->isEmpty())
    <div class="py-3 text-center text-muted small">
        No previous encounters recorded for this patient.
    </div>
@else
    @if(($totalCount ?? $pastEncounters->count()) > $pastEncounters->count())
        <div class="small text-muted mb-2" style="font-size:11.5px">
            Showing latest {{ $pastEncounters->count() }} of {{ $totalCount }} past visits.
        </div>
    @endif

    <div class="pmh-timeline" style="border-left:2px solid #cbd5e1;margin-left:7px;padding-left:16px">
        @foreach($pastEncounters as $idx => $pastEnc)
            @php
                $isFirst = $idx === 0;
                $isLast = $idx === ($pastEncounters->count() - 1);
                $bodyId = 'pmh-enc-body-' . $pastEnc->id;
                $vital = $pastEnc->vitalSigns->sortByDesc('created_at')->first();
                $pConsultations = $pastEnc->consultations;
                $pOrders = $pastEnc->serviceOrders;
                $pAdmissions = $pastEnc->admissions;
                $pReferrals = $pastEnc->serviceReferrals;
                $visitDate = $pastEnc->visit_date?->format('d M Y, H:i') ?? $pastEnc->created_at?->format('d M Y, H:i') ?? 'N/A';

                $priority = $vital?->overall_priority;
                $prioColor = match(strtolower($priority ?? '')) {
                    'red', 'critical', 'high' => '#dc2626',
                    'yellow', 'urgent', 'orange' => '#d97706',
                    default => '#059669',
                };

                $vitalsParts = [];
                if ($vital) {
                    if ($vital->temperature) $vitalsParts[] = 'Temp ' . $vital->temperature . '°C';
                    if ($vital->blood_pressure_systolic || $vital->blood_pressure_diastolic) {
                        $vitalsParts[] = 'BP ' . ($vital->blood_pressure_systolic ?? '?') . '/' . ($vital->blood_pressure_diastolic ?? '?');
                    }
                    if ($vital->pulse_rate) $vitalsParts[] = 'Pulse ' . $vital->pulse_rate . ' bpm';
                    if ($vital->spo2) $vitalsParts[] = 'SpO2 ' . $vital->spo2 . '%';
                    if ($vital->respiration_rate) $vitalsParts[] = 'RR ' . $vital->respiration_rate . '/min';
                    if ($vital->weight) $vitalsParts[] = 'Wt ' . $vital->weight . 'kg';
                    if ($vital->height) $vitalsParts[] = 'Ht ' . $vital->height . 'cm';
                    if ($vital->bmi) $vitalsParts[] = 'BMI ' . $vital->bmi;
                }
            @endphp

            <div class="pmh-tl-item" style="position:relative;{{ $isLast ? 'padding-bottom:2px;' : 'padding-bottom:12px;margin-bottom:12px;border-bottom:1px solid #dce3ec;' }}">
                <span style="position:absolute;left:-22px;top:4px;width:10px;height:10px;border-radius:50%;background:{{ $isFirst ? '#334155' : '#94a3b8' }};border:2px solid #f1f5f9"></span>

                {{-- Clickable summary row --}}
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2"
                     data-pmh-toggle="{{ $bodyId }}"
                     style="cursor:pointer">
                    <div style="font-size:12.5px;line-height:1.4">
                        <span class="fw-bold" style="color:#1e293b">{{ $visitDate }}</span>
                        @if($pastEnc->facility)
                            <span style="color:#64748b"> &middot; {{ $pastEnc->facility->name }}</span>
                        @endif
                        @if($pastEnc->program)
                            <span style="color:#64748b"> &middot; {{ $pastEnc->program->name }}</span>
                        @endif
                        @if($pastEnc->nature_of_visit)
                            <span style="color:#64748b"> &middot; {{ $pastEnc->nature_of_visit }}</span>
                        @endif
                    </div>
                    <div class="d-flex align-items-center gap-2" style="font-size:11.5px;color:#475569">
                        @if($priority)
                            <span class="d-inline-flex align-items-center gap-1 fw-semibold" style="color:{{ $prioColor }}">
                                <span style="width:6px;height:6px;border-radius:50%;background:{{ $prioColor }};display:inline-block"></span>
                                {{ $priority }}
                            </span>
                        @endif
                        <span style="color:#475569;font-weight:600">
                            {{ $pastEnc->status }}{{ $pastEnc->outcome ? ' (' . $pastEnc->outcome . ')' : '' }}
                        </span>
                        <span class="material-symbols-outlined pmh-enc-chevron" style="font-size:16px;color:#64748b;transition:transform .2s ease;{{ $isFirst ? 'transform:rotate(180deg);' : '' }}">expand_more</span>
                    </div>
                </div>

                {{-- Expanded encounter details --}}
                <div id="{{ $bodyId }}" style="display:{{ $isFirst ? 'block' : 'none' }};border-top:1px solid #e2e8f0;padding-top:10px;margin-top:8px;font-size:12.5px;color:#334155;line-height:1.5">
                    @if($pastEnc->reason_for_visit || $pastEnc->mode_of_entry || $pastEnc->follow_up_date)
                        <div class="mb-2" style="color:#475569">
                            @if($pastEnc->mode_of_entry)
                                <span class="me-3"><strong style="color:#334155">Entry:</strong> {{ $pastEnc->mode_of_entry }}</span>
                            @endif
                            @if($pastEnc->follow_up_date)
                                <span class="me-3"><strong style="color:#334155">Follow-up:</strong> {{ $pastEnc->follow_up_date->format('d M Y') }}</span>
                            @endif
                            @if($pastEnc->reason_for_visit)
                                <div><strong style="color:#334155">Reason:</strong> {{ $pastEnc->reason_for_visit }}</div>
                            @endif
                        </div>
                    @endif

                    {{-- Triage / Vitals --}}
                    <div class="mb-2">
                        <span class="fw-semibold" style="color:#1e293b">Triage:</span>
                        @if($vital)
                            <span>{{ !empty($vitalsParts) ? implode(' · ', $vitalsParts) : 'Vitals recorded' }}</span>
                            @if($vital->takenBy)
                                <span class="text-muted">({{ $vital->takenBy->name }})</span>
                            @endif
                            @if(!empty($vital->notes))
                                <div class="mt-1 ps-2" style="border-left:2px solid #94a3b8;color:#475569;white-space:pre-wrap"><strong>Triage Note:</strong> {{ $vital->notes }}</div>
                            @endif
                        @else
                            <span class="text-muted fst-italic">No triage vitals recorded</span>
                        @endif
                    </div>

                    {{-- Consultations --}}
                    @foreach($pConsultations as $pCon)
                        <div class="mt-2 pt-2" style="border-top:1px dashed #cbd5e1">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                                <span class="fw-semibold" style="color:#1e293b">
                                    Consultation{{ $pCon->doctor ? ' — Dr. ' . $pCon->doctor->name : '' }}
                                    <span class="text-muted fw-normal">({{ $pCon->status }})</span>
                                </span>
                                <a href="{{ route('doctor.consultation.show', $pCon) }}" target="_blank" style="font-size:11.5px;font-weight:600;color:#334155;text-decoration:none">
                                    Open full consultation &rarr;
                                </a>
                            </div>

                            @if($pCon->past_medical_history)
                                <div class="mb-1"><strong>Past Medical History:</strong> <span style="white-space:pre-wrap">{{ $pCon->past_medical_history }}</span></div>
                            @endif
                            @if($pCon->presenting_complaints)
                                <div class="mb-1"><strong>Complaints:</strong> <span style="white-space:pre-wrap">{{ $pCon->presenting_complaints }}</span></div>
                            @endif
                            @if($pCon->history_of_present_illness && $pCon->history_of_present_illness !== $pCon->past_medical_history)
                                <div class="mb-1"><strong>HPI:</strong> <span style="white-space:pre-wrap">{{ $pCon->history_of_present_illness }}</span></div>
                            @endif
                            @if($pCon->physical_examination)
                                <div class="mb-1"><strong>Examination:</strong> <span style="white-space:pre-wrap">{{ $pCon->physical_examination }}</span></div>
                            @endif
                            @if($pCon->clinical_note)
                                <div class="mb-1"><strong>Clinical Note:</strong> <span style="white-space:pre-wrap">{{ $pCon->clinical_note }}</span></div>
                            @endif

                            @if($pCon->diagnoses->isNotEmpty())
                                <div class="mt-1">
                                    <strong>Diagnoses:</strong>
                                    <div class="d-inline-flex flex-wrap gap-1 align-middle ms-1">
                                        @foreach($pCon->diagnoses as $dx)
                                            <span style="background:#e2e8f0;color:#1e293b;padding:1px 7px;border-radius:4px;font-size:11px">
                                                {{ $dx->icdCode?->code ?? '' }} {{ $dx->icdCode?->description ?? 'Unknown' }} &middot; {{ $dx->diagnosis_type }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            @if($pCon->prescriptions->isNotEmpty())
                                <div class="mt-1">
                                    <strong>Prescriptions:</strong>
                                    <ul class="mb-0 ps-3">
                                        @foreach($pCon->prescriptions as $rx)
                                            @foreach($rx->items as $item)
                                                <li>
                                                    {{ $item->drug?->name ?? 'Drug' }}
                                                    @if($item->dosage || $item->frequency || $item->duration)
                                                        — {{ trim(($item->dosage ?? '') . ' ' . ($item->frequency ?? '') . ($item->duration ? ' for ' . $item->duration . ' days' : '')) }}
                                                    @endif
                                                    @if($item->instructions)
                                                        <span class="text-muted">({{ $item->instructions }})</span>
                                                    @endif
                                                    <span class="text-muted">&middot; {{ $item->dispensing_status }}</span>
                                                </li>
                                            @endforeach
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @if($pCon->procedures->isNotEmpty())
                                <div class="mt-1">
                                    <strong>Procedures:</strong>
                                    {{ $pCon->procedures->pluck('procedure_name')->filter()->implode(', ') }}
                                </div>
                            @endif
                        </div>
                    @endforeach

                    {{-- Investigations / Lab & Radiology --}}
                    @if($pOrders->isNotEmpty())
                        <div class="mt-2 pt-2" style="border-top:1px dashed #cbd5e1">
                            <strong>Investigations:</strong>
                            <ul class="mb-0 ps-3">
                                @foreach($pOrders as $order)
                                    @foreach($order->items as $oItem)
                                        @php $res = $oItem->latestResult; @endphp
                                        <li>
                                            {{ $oItem->serviceItem?->name ?? 'Investigation' }}
                                            <span class="text-muted">— {{ ucfirst(str_replace('_', ' ', $oItem->status)) }}</span>
                                            @if($res)
                                                @if($res->result_value)
                                                    &middot; <strong>{{ $res->result_value }}</strong>
                                                @endif
                                                @if($res->reference_range)
                                                    <span class="text-muted">(Ref: {{ $res->reference_range }})</span>
                                                @endif
                                                @if($res->remark)
                                                    <span class="text-muted">&middot; {{ $res->remark }}</span>
                                                @endif
                                                @if($res->result_note)
                                                    <div class="text-muted">{{ $res->result_note }}</div>
                                                @endif
                                            @endif
                                        </li>
                                    @endforeach
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Admissions & Referrals --}}
                    @if($pAdmissions->isNotEmpty() || $pReferrals->isNotEmpty())
                        <div class="mt-2 pt-2" style="border-top:1px dashed #cbd5e1">
                            @foreach($pAdmissions as $adm)
                                <div>
                                    <strong>Admission:</strong>
                                    {{ $adm->ward?->name ?? 'Ward' }}{{ $adm->bed ? ' · Bed ' . $adm->bed->name : '' }}
                                    ({{ ucfirst($adm->admission_type ?? 'inpatient') }}){{ $adm->admission_date ? ' · ' . $adm->admission_date->format('d M Y') : '' }}
                                </div>
                            @endforeach
                            @foreach($pReferrals as $ref)
                                <div>
                                    <strong>Referral ({{ ucfirst($ref->referral_type ?? 'patient') }}):</strong>
                                    {{ $ref->toFacility?->name ?? 'External Facility' }}{{ $ref->serviceItem ? ' — ' . $ref->serviceItem->name : '' }}
                                    <span class="text-muted">&middot; {{ ucfirst($ref->status ?? 'pending') }}</span>
                                    @if($ref->reason)
                                        <span class="text-muted">({{ $ref->reason }})</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
