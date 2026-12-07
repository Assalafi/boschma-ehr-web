<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th>Patient</th>
        <th>Program</th>
        <th>Doctor</th>
        <th>Complaint</th>
        <th>Started</th>
        <th>Duration</th>
        <th style="text-align:center">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $group)
        @php
          $groupId = 'consultation-' . $group->patient_id;
          $olderCount = $group->older->count();
          $rows = collect([$group->primary])->concat($group->older);
        @endphp
        @foreach($rows as $rowIdx => $encounter)
          @php
            $isOlder = $rowIdx > 0;
            $isLastOlder = $isOlder && ($rowIdx === $rows->count() - 1);
            $consultation = $encounter->consultations->first();
            $doctor = $consultation?->doctor;
            $startTime = $consultation?->created_at ?? $encounter->updated_at;
            $patientName = $encounter->patient?->enrollee_name ?? 'N/A';
            $visitDateLabel = $encounter->visit_date?->format('d M Y, H:i') ?? $encounter->created_at->format('d M Y, H:i');
          @endphp
          <tr
            class="{{ $isOlder ? ('older-encounter-row' . ($isLastOlder ? ' older-last-row' : '')) : ('patient-group-row' . ($olderCount > 0 ? ' has-older' : '')) }}"
            @if($isOlder) data-group-child="{{ $groupId }}" @elseif($olderCount > 0) data-accordion-row="{{ $groupId }}" aria-expanded="false" tabindex="0" title="Click row to expand {{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}" @endif
          >
            <td data-label="Patient" class="cell-patient">
              <div style="display:flex;align-items:center;gap:12px">
                <div style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;background:#dbeafe">
                  @if($encounter->patient?->enrollee_photo ?? false)
                    <img src="{{ $encounter->patient->enrollee_photo }}" style="width:100%;height:100%;object-fit:cover" alt="">
                  @else
                    <span class="material-symbols-outlined" style="font-size:18px;color:#2563eb">person</span>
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
            <td data-label="Doctor">
              @if($doctor)
              <div style="display:inline-flex;align-items:center;gap:8px">
                <div style="width:30px;height:30px;border-radius:8px;background:#e6f5ed;display:flex;align-items:center;justify-content:center">
                  <span class="material-symbols-outlined" style="font-size:15px;color:#016634">person</span>
                </div>
                <div style="text-align:left">
                  <div style="font-weight:500;font-size:12px;color:#1e293b">{{ $doctor->name }}</div>
                  <div style="font-size:10px;color:#94a3b8">{{ $doctor->title ?? 'Doctor' }}</div>
                </div>
              </div>
              @else <span style="color:#94a3b8;font-size:12px">Not assigned</span> @endif
            </td>
            <td data-label="Complaint" style="font-size:12px;color:#475569;max-width:160px">{{ Str::limit($encounter->reason_for_visit ?? '', 50) ?: '—' }}</td>
            <td data-label="Started" style="font-size:12px;color:#64748b">{{ $consultation?->created_at?->format('H:i') ?? $encounter->updated_at->format('H:i') }}</td>
            <td data-label="Duration">
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#dbeafe;color:#1e40af">{{ $startTime->diffForHumans(null, true) }}</span>
            </td>
            <td data-label="Action" class="cell-actions" style="text-align:center">
              <div style="display:inline-flex;align-items:center;gap:6px;justify-content:center;flex-wrap:wrap">
                @if($consultation && $consultation->status !== \App\Models\ClinicalConsultation::STATUS_COMPLETED)
                <a href="{{ route('doctor.consultation.start', $encounter) }}" style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;border-radius:8px;font-size:12px;font-weight:600;background:#016634;color:#fff;text-decoration:none">
                  <span class="material-symbols-outlined" style="font-size:14px">play_arrow</span> Continue
                </a>
                @if(!$encounter->facilityClaim)
                  <button
                    type="button"
                    class="doc-btn-noshow btn-no-show"
                    title="Mark as No Show"
                    data-no-show-url="{{ route('doctor.queue.no-show', $encounter) }}"
                    data-patient-name="{{ $patientName }}"
                    data-visit-date="{{ $visitDateLabel }}"
                    data-return-tab="inConsultation"
                  >
                    <span class="material-symbols-outlined" style="font-size:15px">person_off</span>
                  </button>
                @endif
                @elseif($consultation)
                <a href="{{ route('doctor.consultation.show', $consultation) }}" style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;border-radius:8px;font-size:12px;font-weight:600;background:#059669;color:#fff;text-decoration:none">
                  <span class="material-symbols-outlined" style="font-size:14px">visibility</span> View
                </a>
                @else
                <a href="{{ route('doctor.consultation.start', $encounter) }}" style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;border-radius:8px;font-size:12px;font-weight:600;background:#016634;color:#fff;text-decoration:none">
                  <span class="material-symbols-outlined" style="font-size:14px">play_arrow</span> Start
                </a>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="7" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#2563eb;opacity:.4">medical_services</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No Active Consultations</h5>
          <p style="color:#94a3b8;font-size:13px">No patients are currently in consultation.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>
