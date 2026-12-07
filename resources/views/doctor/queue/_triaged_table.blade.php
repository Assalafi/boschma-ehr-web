<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th style="width:56px">Queue</th>
        <th style="width:90px">Priority</th>
        <th>Patient</th>
        <th>Program</th>
        <th>Complaint</th>
        <th>Vitals</th>
        <th>Wait</th>
        <th style="text-align:center">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $groupIndex => $group)
        @php
          $groupId = 'triaged-' . $group->patient_id;
          $olderCount = $group->older->count();
          $rows = collect([$group->primary])->concat($group->older);
        @endphp
        @foreach($rows as $rowIdx => $encounter)
          @php
            $isOlder = $rowIdx > 0;
            $isLastOlder = $isOlder && ($rowIdx === $rows->count() - 1);
            $vitalSign = $encounter->vitalSigns->first();
            $rawPriority = strtolower($vitalSign?->overall_priority ?? '');
            $priority = in_array($rawPriority, ['red','critical','high','1','2']) ? 'Red'
                      : (in_array($rawPriority, ['yellow','urgent','orange','3']) ? 'Yellow' : 'Green');
            $priorityLabel = ['Red'=>'Critical','Yellow'=>'Urgent','Green'=>'Normal'];
            $bg = ['Red'=>'#fee2e2','Yellow'=>'#fef3c7','Green'=>'#e6f5ed'];
            $fg = ['Red'=>'#dc2626','Yellow'=>'#d97706','Green'=>'#016634'];
            $waitMinutes = $encounter->created_at->diffInMinutes();
            $patientName = $encounter->patient?->enrollee_name ?? 'N/A';
            $visitDateLabel = $encounter->visit_date?->format('d M Y, H:i') ?? $encounter->created_at->format('d M Y, H:i');
          @endphp
          <tr
            class="{{ $isOlder ? ('older-encounter-row' . ($isLastOlder ? ' older-last-row' : '')) : ('patient-group-row' . ($olderCount > 0 ? ' has-older' : '')) }}"
            @if($isOlder) data-group-child="{{ $groupId }}" @elseif($olderCount > 0) data-accordion-row="{{ $groupId }}" aria-expanded="false" tabindex="0" title="Click row to expand {{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}" @endif
            style="{{ !$isOlder && $priority === 'Red' ? 'background:#fff5f5;' : '' }}"
          >
            <td data-label="Queue">
              @if(!$isOlder)
                <span style="display:inline-flex;align-items:center;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#f1f5f9;color:#475569">{{ ($pageStartIndex ?? 0) + $groupIndex + 1 }}</span>
              @else
                <span style="display:inline-flex;align-items:center;padding:3px 8px;border-radius:20px;font-size:11px;font-weight:600;background:#e2e8f0;color:#475569" title="Older visit">↳</span>
              @endif
            </td>
            <td data-label="Priority">
              <span style="display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:{{ $bg[$priority] }};color:{{ $fg[$priority] }}">
                @if($priority == 'Red')<span class="material-symbols-outlined" style="font-size:12px">warning</span>@endif
                {{ $priorityLabel[$priority] ?? $priority }}
              </span>
            </td>
            <td data-label="Patient" class="cell-patient">
              <div style="display:flex;align-items:center;gap:12px">
                <div style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;background:{{ $bg[$priority] }}">
                  @if($encounter->patient?->enrollee_photo ?? false)
                    <img src="{{ $encounter->patient->enrollee_photo }}" style="width:100%;height:100%;object-fit:cover" alt="">
                  @else
                    <span class="material-symbols-outlined" style="font-size:18px;color:{{ $fg[$priority] }}">person</span>
                  @endif
                </div>
                <div>
                  <div style="font-weight:600;color:#1e293b;font-size:13px">{{ $patientName }}</div>
                  <div style="font-size:11px;color:#94a3b8">{{ $encounter->patient?->enrollee_number ?? '' }}</div>
                  <div style="font-size:10px;color:#94a3b8">{{ $encounter->patient?->enrollee_gender ?? '' }}{{ $encounter->patient?->enrollee_dob ? ' | ' . \Carbon\Carbon::parse($encounter->patient->enrollee_dob)->age . ' yrs' : '' }}</div>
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
            <td data-label="Vitals">
              @if($vitalSign)
              <div style="font-size:11px;color:#475569;line-height:1.6">
                <span><strong>T:</strong> {{ $vitalSign->temperature }}°C</span><br>
                <span><strong>BP:</strong> {{ $vitalSign->blood_pressure_systolic }}/{{ $vitalSign->blood_pressure_diastolic }}</span><br>
                <span><strong>P:</strong> {{ $vitalSign->pulse_rate }} | <strong>SpO2:</strong> {{ $vitalSign->spo2 }}%</span>
              </div>
              @else <span style="color:#94a3b8;font-size:12px">No vitals</span> @endif
            </td>
            <td data-label="Wait">
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:{{ $waitMinutes > 60 ? '#fee2e2' : ($waitMinutes > 30 ? '#fef3c7' : '#f1f5f9') }};color:{{ $waitMinutes > 60 ? '#991b1b' : ($waitMinutes > 30 ? '#92400e' : '#475569') }}">{{ $encounter->created_at->diffForHumans(null, true) }}</span>
            </td>
            <td data-label="Action" class="cell-actions" style="text-align:center">
              <div style="display:inline-flex;align-items:center;gap:6px;justify-content:center;flex-wrap:wrap">
                <a href="{{ route('doctor.consultation.start', $encounter) }}" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;border-radius:8px;font-size:12px;font-weight:600;background:#016634;color:#fff;text-decoration:none;transition:background .15s" onmouseover="this.style.background='#01552b'" onmouseout="this.style.background='#016634'">
                  <span class="material-symbols-outlined" style="font-size:14px">play_arrow</span> Start
                </a>
                @if(!$encounter->facilityClaim)
                  <button
                    type="button"
                    class="doc-btn-noshow btn-no-show"
                    title="Mark as No Show"
                    data-no-show-url="{{ route('doctor.queue.no-show', $encounter) }}"
                    data-patient-name="{{ $patientName }}"
                    data-visit-date="{{ $visitDateLabel }}"
                    data-return-tab="triaged"
                  >
                    <span class="material-symbols-outlined" style="font-size:15px">person_off</span>
                  </button>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="8" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#059669;opacity:.5">check_circle</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No Patients Awaiting Consultation</h5>
          <p style="color:#94a3b8;font-size:13px">All triaged patients have been attended to.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>
