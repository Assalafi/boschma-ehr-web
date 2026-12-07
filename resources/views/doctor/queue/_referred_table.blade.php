<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th>Patient</th>
        <th>Program</th>
        <th>Reason</th>
        <th>Referred To</th>
        <th>Doctor</th>
        <th>Date</th>
        <th style="text-align:center">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $group)
        @php
          $groupId = 'referred-' . $group->patient_id;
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
                ->first();
            $toFacility = $referral ? \App\Models\Facility::find($referral->to_facility_id) : null;
            $patientName = $encounter->patient?->enrollee_name ?? 'N/A';
            $visitDateLabel = $encounter->visit_date?->format('d M Y, H:i') ?? $encounter->created_at->format('d M Y, H:i');
          @endphp
          <tr
            class="{{ $isOlder ? ('older-encounter-row' . ($isLastOlder ? ' older-last-row' : '')) : ('patient-group-row' . ($olderCount > 0 ? ' has-older' : '')) }}"
            @if($isOlder) data-group-child="{{ $groupId }}" @elseif($olderCount > 0) data-accordion-row="{{ $groupId }}" aria-expanded="false" tabindex="0" title="Click row to expand {{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}" @endif
            style="{{ !$isOlder ? 'background:#fffbf5;' : '' }}"
          >
            <td data-label="Patient" class="cell-patient">
              <div style="display:flex;align-items:center;gap:12px">
                <div style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;background:#fef3e8">
                  @if($encounter->patient?->enrollee_photo ?? false)
                    <img src="{{ $encounter->patient->enrollee_photo }}" style="width:100%;height:100%;object-fit:cover" alt="">
                  @else
                    <span class="material-symbols-outlined" style="font-size:18px;color:#e67e22">person</span>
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
            <td data-label="Reason" style="font-size:12px;color:#475569;max-width:180px">{{ Str::limit($referral->reason ?? $encounter->reason_for_visit ?? '', 60) ?: '—' }}</td>
            <td data-label="Referred To">
              @if($toFacility)
              <div style="display:inline-flex;align-items:center;gap:8px">
                <div style="width:30px;height:30px;border-radius:8px;background:#fef3e8;display:flex;align-items:center;justify-content:center">
                  <span class="material-symbols-outlined" style="font-size:15px;color:#e67e22">local_hospital</span>
                </div>
                <div style="text-align:left">
                  <div style="font-weight:500;font-size:12px;color:#1e293b">{{ $toFacility->name }}</div>
                  <div style="font-size:10px;color:#94a3b8">{{ $referral->status ?? 'pending' }}</div>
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
            <td data-label="Date" style="font-size:12px;color:#64748b">{{ $encounter->updated_at->format('d M Y H:i') }}</td>
            <td data-label="Action" class="cell-actions" style="text-align:center">
              <div style="display:inline-flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:center">
                @if($consultation)
                <a href="{{ route('doctor.consultation.show', $consultation) }}" style="display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:#e67e22;color:#fff;text-decoration:none">
                  <span class="material-symbols-outlined" style="font-size:14px">visibility</span> View
                </a>
                @else <span style="color:#94a3b8;font-size:12px">N/A</span> @endif
                @if($referral && $referral->status === 'pending')
                <form method="POST" action="{{ route('doctor.queue.recall-referral', $encounter) }}" style="margin:0" onsubmit="return confirm('Recall this referral and continue consultation on this patient?')">
                  @csrf
                  <button type="submit" style="display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:#2563eb;color:#fff;border:none;cursor:pointer">
                    <span class="material-symbols-outlined" style="font-size:14px">undo</span> Recall
                  </button>
                </form>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="7" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#e67e22;opacity:.4">arrow_forward</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No Referred Patients</h5>
          <p style="color:#94a3b8;font-size:13px">No patients have been referred from this facility.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>
