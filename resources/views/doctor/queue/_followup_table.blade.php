<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th>Patient</th>
        <th>Program</th>
        <th>Complaint</th>
        <th>Doctor</th>
        <th>Follow-up Date</th>
        <th>Status</th>
        <th style="text-align:center">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $group)
        @php
          $groupId = 'followup-' . $group->patient_id;
          $olderCount = $group->older->count();
          $rows = collect([$group->primary])->concat($group->older);
        @endphp
        @foreach($rows as $rowIdx => $encounter)
          @php
            $isOlder = $rowIdx > 0;
            $isLastOlder = $isOlder && ($rowIdx === $rows->count() - 1);
            $consultation = $encounter->consultations->first();
            $doctor = $consultation?->doctor;
            $followUpDate = $encounter->follow_up_date;
            $isOverdue = $followUpDate && $followUpDate->isPast();
            $isDueToday = $followUpDate && $followUpDate->isToday();
            $patientName = $encounter->patient?->enrollee_name ?? 'N/A';
            $visitDateLabel = $encounter->visit_date?->format('d M Y, H:i') ?? $encounter->created_at->format('d M Y, H:i');
            $rowBg = $isOverdue ? '#fef2f2' : ($isDueToday ? '#fffbeb' : '#fffdf7');
          @endphp
          <tr
            class="{{ $isOlder ? ('older-encounter-row' . ($isLastOlder ? ' older-last-row' : '')) : ('patient-group-row' . ($olderCount > 0 ? ' has-older' : '')) }}"
            @if($isOlder) data-group-child="{{ $groupId }}" @elseif($olderCount > 0) data-accordion-row="{{ $groupId }}" aria-expanded="false" tabindex="0" title="Click row to expand {{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}" @endif
            style="{{ !$isOlder ? 'background:' . $rowBg . ';' : '' }}"
          >
            <td data-label="Patient" class="cell-patient">
              <div style="display:flex;align-items:center;gap:12px">
                <div style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;background:#fef3c7">
                  @if($encounter->patient?->enrollee_photo ?? false)
                    <img src="{{ $encounter->patient->enrollee_photo }}" style="width:100%;height:100%;object-fit:cover" alt="">
                  @else
                    <span class="material-symbols-outlined" style="font-size:18px;color:#d97706">person</span>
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
            <td data-label="Complaint" style="font-size:12px;color:#475569;max-width:160px">{{ Str::limit($encounter->reason_for_visit ?? '', 50) ?: '—' }}</td>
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
            <td data-label="Follow-up Date">
              @if($followUpDate)
                <div style="font-weight:600;font-size:12px;color:{{ $isOverdue ? '#dc2626' : ($isDueToday ? '#d97706' : '#1e293b') }}">
                  {{ $followUpDate->format('d M Y') }}
                </div>
                <div style="font-size:10px;color:{{ $isOverdue ? '#dc2626' : '#94a3b8' }}">
                  {{ $isOverdue ? 'Overdue' : ($isDueToday ? 'Due today' : $followUpDate->diffForHumans()) }}
                </div>
              @else
                <span style="color:#94a3b8;font-size:12px">Not set</span>
              @endif
            </td>
            <td data-label="Status">
              @if($isOverdue)
                <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#fee2e2;color:#dc2626">Overdue</span>
              @elseif($isDueToday)
                <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#fef3c7;color:#d97706">Due Today</span>
              @else
                <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#dbeafe;color:#2563eb">Scheduled</span>
              @endif
            </td>
            <td data-label="Action" class="cell-actions" style="text-align:center">
              @if($consultation)
              <div style="display:inline-flex;gap:6px;justify-content:center;flex-wrap:wrap">
                <a href="{{ route('doctor.consultation.show', $consultation) }}" style="display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:#d97706;color:#fff;text-decoration:none">
                  <span class="material-symbols-outlined" style="font-size:14px">visibility</span> View
                </a>
                <form method="POST" action="{{ route('doctor.consultation.resume', $consultation) }}" style="display:inline;margin:0">
                  @csrf
                  <button type="submit" style="display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:#016634;color:#fff;border:none;cursor:pointer;transition:all .15s" onmouseover="this.style.background='#01552b'" onmouseout="this.style.background='#016634'" onclick="return confirm('Resume this consultation? This will change the status from completed to in-progress.')">
                    <span class="material-symbols-outlined" style="font-size:14px">play_arrow</span> Continue
                  </button>
                </form>
              </div>
              @else <span style="color:#94a3b8;font-size:12px">N/A</span> @endif
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="7" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#d97706;opacity:.4">event</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No Follow-up Patients</h5>
          <p style="color:#94a3b8;font-size:13px">No patients are currently scheduled for follow-up.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>
