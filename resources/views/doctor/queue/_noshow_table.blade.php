<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th>Patient</th>
        <th>Program</th>
        <th>Complaint</th>
        <th>Visit Date</th>
        <th>Marked No Show</th>
        <th>Status</th>
        <th style="text-align:center">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $group)
        @php
          $groupId = 'noshow-' . $group->patient_id;
          $olderCount = $group->older->count();
          $rows = collect([$group->primary])->concat($group->older);
        @endphp
        @foreach($rows as $rowIdx => $encounter)
          @php
            $isOlder = $rowIdx > 0;
            $isLastOlder = $isOlder && ($rowIdx === $rows->count() - 1);
            $patientName = $encounter->patient?->enrollee_name ?? 'N/A';
            $visitDateLabel = $encounter->visit_date?->format('d M Y, H:i') ?? $encounter->created_at->format('d M Y, H:i');
          @endphp
          <tr
            class="{{ $isOlder ? ('older-encounter-row' . ($isLastOlder ? ' older-last-row' : '')) : ('patient-group-row' . ($olderCount > 0 ? ' has-older' : '')) }}"
            @if($isOlder) data-group-child="{{ $groupId }}" @elseif($olderCount > 0) data-accordion-row="{{ $groupId }}" aria-expanded="false" tabindex="0" title="Click row to expand {{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}" @endif
            style="{{ !$isOlder ? 'background:#fff9f9;' : '' }}"
          >
            <td data-label="Patient" class="cell-patient">
              <div style="display:flex;align-items:center;gap:12px">
                <div style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;background:#fee2e2">
                  @if($encounter->patient?->enrollee_photo ?? false)
                    <img src="{{ $encounter->patient->enrollee_photo }}" style="width:100%;height:100%;object-fit:cover" alt="">
                  @else
                    <span class="material-symbols-outlined" style="font-size:18px;color:#dc2626">person_off</span>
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
            <td data-label="Complaint" style="font-size:12px;color:#475569;max-width:180px">{{ Str::limit($encounter->reason_for_visit ?? '', 50) ?: '—' }}</td>
            <td data-label="Visit Date" style="font-size:12px;color:#64748b">{{ $visitDateLabel }}</td>
            <td data-label="Marked No Show" style="font-size:12px;color:#64748b">{{ $encounter->updated_at->format('d M Y H:i') }}</td>
            <td data-label="Status">
              <span class="doc-badge doc-badge-red">
                <span class="material-symbols-outlined" style="font-size:12px">person_off</span>
                No Show
              </span>
            </td>
            <td data-label="Action" class="cell-actions" style="text-align:center">
              @if(!$encounter->facilityClaim)
                <form method="POST" action="{{ route('doctor.queue.restore-no-show', $encounter) }}" style="display:inline;margin:0" onsubmit="return confirm('Restore this No Show encounter back to the active queue?')">
                  @csrf
                  <button type="submit" style="display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:#016634;color:#fff;border:none;cursor:pointer;transition:background .15s" onmouseover="this.style.background='#01552b'" onmouseout="this.style.background='#016634'">
                    <span class="material-symbols-outlined" style="font-size:14px">restore</span> Restore
                  </button>
                </form>
              @else
                <span style="color:#94a3b8;font-size:12px">—</span>
              @endif
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="7" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#ef4444;opacity:.4">person_off</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No No-Show Patients</h5>
          <p style="color:#94a3b8;font-size:13px">Patients marked as No Show from the queue will appear here.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>
