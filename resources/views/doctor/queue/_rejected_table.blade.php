<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th>Patient</th>
        <th>Program</th>
        <th>Rejection Reason</th>
        <th>Referred Facility</th>
        <th>Doctor</th>
        <th>Rejected Date</th>
        <th style="text-align:center">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $group)
        @php
          $groupId = 'rejected-' . $group->patient_id;
          $olderCount = $group->older->count();
          $rows = collect([$group->primary])->concat($group->older);
        @endphp
        @foreach($rows as $rowIdx => $encounter)
          @php
            $isOlder = $rowIdx > 0;
            $isLastOlder = $isOlder && ($rowIdx === $rows->count() - 1);
            $consultation = $encounter->consultations->first();
            $doctor = $consultation?->doctor;
            $referral = \DB::table('service_referrals')
                ->where('encounter_id', $encounter->id)
                ->where('referral_type', 'patient')
                ->whereNull('service_item_id')
                ->orderByDesc('created_at')
                ->first();
            $toFacility = $referral ? \App\Models\Facility::find($referral->to_facility_id) : null;
            $rejectedByUser = ($referral && $referral->rejected_by) ? \App\Models\User::find($referral->rejected_by) : null;
            $patientName = $encounter->patient?->enrollee_name ?? 'N/A';
            $visitDateLabel = $encounter->visit_date?->format('d M Y, H:i') ?? $encounter->created_at->format('d M Y, H:i');
          @endphp
          <tr
            class="{{ $isOlder ? ('older-encounter-row' . ($isLastOlder ? ' older-last-row' : '')) : ('patient-group-row' . ($olderCount > 0 ? ' has-older' : '')) }}"
            @if($isOlder) data-group-child="{{ $groupId }}" @elseif($olderCount > 0) data-accordion-row="{{ $groupId }}" aria-expanded="false" tabindex="0" title="Click row to expand {{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}" @endif
            style="{{ !$isOlder ? 'background:#fff8f8;' : '' }}"
          >
            <td data-label="Patient" class="cell-patient">
              <div style="display:flex;align-items:center;gap:12px">
                <div style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;background:#fee2e2">
                  @if($encounter->patient?->enrollee_photo ?? false)
                    <img src="{{ $encounter->patient->enrollee_photo }}" style="width:100%;height:100%;object-fit:cover" alt="">
                  @else
                    <span class="material-symbols-outlined" style="font-size:18px;color:#dc2626">person</span>
                  @endif
                </div>
                <div>
                  <div style="font-weight:600;color:#1e293b;font-size:13px">{{ $patientName }}</div>
                  <div style="font-size:11px;color:#94a3b8">{{ $encounter->patient?->enrollee_number ?? '' }}</div>
                  <div style="font-size:10px;color:#64748b;margin-top:2px">Visit: {{ $visitDateLabel }}</div>
                  @if(!$isOlder && $olderCount > 0)
                    <div class="accordion-cue">
                      <span class="material-symbols-outlined accordion-chevron">expand_more</span>
                      <span>{{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}</span>
                    </div>
                  @elseif($isOlder)
                    <span class="older-visit-tag">Older visit</span>
                  @endif
                </div>
              </div>
            </td>
            <td data-label="Program">
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#f1f5f9;color:#475569">{{ $encounter->program?->name ?? 'N/A' }}</span>
            </td>
            <td data-label="Rejection Reason" style="max-width:260px">
              <div style="background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;padding:8px 10px;font-size:12px;color:#991b1b;text-align:left">
                <div style="font-weight:700;display:flex;align-items:center;gap:4px;margin-bottom:3px">
                  <span class="material-symbols-outlined" style="font-size:14px">cancel</span>
                  <span>Rejection Reason:</span>
                </div>
                <div style="color:#1e293b;font-weight:500;word-break:break-word;line-height:1.35">
                  {{ $referral->rejection_reason ?? 'No specific rejection reason provided.' }}
                </div>
                @if($referral && ($referral->rejected_at || $rejectedByUser))
                  <div style="font-size:10px;color:#64748b;margin-top:4px;border-top:1px dashed #fca5a5;padding-top:3px">
                    @if($referral->rejected_at)
                      {{ \Carbon\Carbon::parse($referral->rejected_at)->format('d M Y H:i') }}
                    @endif
                    @if($rejectedByUser)
                      • by {{ $rejectedByUser->name }}
                    @endif
                  </div>
                @endif
              </div>
              @if($referral && $referral->reason)
                <div style="font-size:11px;color:#64748b;margin-top:4px;text-align:left">
                  <span style="font-weight:600">Referred for:</span> {{ Str::limit($referral->reason, 45) }}
                </div>
              @endif
            </td>
            <td data-label="Referred Facility">
              @if($toFacility)
              <div style="display:inline-flex;align-items:center;gap:8px">
                <div style="width:30px;height:30px;border-radius:8px;background:#fee2e2;display:flex;align-items:center;justify-content:center">
                  <span class="material-symbols-outlined" style="font-size:15px;color:#dc2626">local_hospital</span>
                </div>
                <div style="text-align:left">
                  <div style="font-weight:500;font-size:12px;color:#1e293b">{{ $toFacility->name }}</div>
                  <span style="display:inline-flex;padding:1px 6px;border-radius:10px;font-size:10px;font-weight:700;background:#fee2e2;color:#991b1b">Rejected</span>
                </div>
              </div>
              @else <span style="color:#94a3b8;font-size:12px">N/A</span> @endif
            </td>
            <td data-label="Doctor">
              @if($doctor)
              <div style="display:inline-flex;align-items:center;gap:8px">
                <div style="width:30px;height:30px;border-radius:8px;background:#dcfce7;display:flex;align-items:center;justify-content:center">
                  <span class="material-symbols-outlined" style="font-size:15px;color:#059669">person</span>
                </div>
                <div>
                  <div style="font-weight:500;font-size:12px;color:#1e293b">{{ $doctor->name }}</div>
                </div>
              </div>
              @else <span style="color:#94a3b8;font-size:12px">Not assigned</span> @endif
            </td>
            <td data-label="Rejected Date" style="font-size:12px;color:#64748b">
              {{ ($referral && $referral->rejected_at) ? \Carbon\Carbon::parse($referral->rejected_at)->format('d M Y H:i') : $encounter->updated_at->format('d M Y H:i') }}
            </td>
            <td data-label="Action" class="cell-actions" style="text-align:center">
              <div style="display:inline-flex;flex-direction:column;gap:6px;align-items:center">
                <form method="POST" action="{{ route('doctor.queue.resume-rejected', $encounter) }}" style="margin:0;width:100%">
                  @csrf
                  <button type="submit" style="display:inline-flex;align-items:center;justify-content:center;gap:4px;width:100%;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:#016634;color:#fff;border:none;cursor:pointer" title="Resume consultation and edit clinical details">
                    <span class="material-symbols-outlined" style="font-size:15px">edit_note</span> Continue / Edit
                  </button>
                </form>
                @if($consultation)
                <a href="{{ route('doctor.consultation.show', $consultation) }}" style="display:inline-flex;align-items:center;justify-content:center;gap:4px;width:100%;padding:5px 10px;border-radius:8px;font-size:11px;font-weight:600;background:#f8fafc;color:#475569;text-decoration:none;border:1px solid #cbd5e1" title="View consultation summary">
                  <span class="material-symbols-outlined" style="font-size:14px">visibility</span> View Summary
                </a>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="7" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#dc2626;opacity:.4">cancel</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No Rejected Patients</h5>
          <p style="color:#94a3b8;font-size:13px">There are currently no rejected referral patients for this facility.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>
