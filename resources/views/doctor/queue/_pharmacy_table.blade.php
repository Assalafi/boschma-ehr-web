<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th>Patient</th>
        <th>Program</th>
        <th>Prescriptions</th>
        <th>Prescribed By</th>
        <th>Wait</th>
        <th style="text-align:center">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $group)
        @php
          $groupId = 'pharmacy-' . $group->patient_id;
          $olderCount = $group->older->count();
          $rows = collect([$group->primary])->concat($group->older);
        @endphp
        @foreach($rows as $rowIdx => $encounter)
          @php
            $isOlder = $rowIdx > 0;
            $isLastOlder = $isOlder && ($rowIdx === $rows->count() - 1);
            $consultation = $encounter->consultations->first();
            $prescriptions = $consultation ? \App\Models\Prescription::where('clinical_consultation_id', $consultation->id)->with('items.drug')->get() : collect();
            $startTime = $prescriptions->first()?->created_at ?? $encounter->updated_at;
            $waitMinutes = $startTime->diffInMinutes();
            $patientName = $encounter->patient?->enrollee_name ?? 'N/A';
            $visitDateLabel = $encounter->visit_date?->format('d M Y, H:i') ?? $encounter->created_at->format('d M Y, H:i');
          @endphp
          <tr
            class="{{ $isOlder ? ('older-encounter-row' . ($isLastOlder ? ' older-last-row' : '')) : ('patient-group-row' . ($olderCount > 0 ? ' has-older' : '')) }}"
            @if($isOlder) data-group-child="{{ $groupId }}" @elseif($olderCount > 0) data-accordion-row="{{ $groupId }}" aria-expanded="false" tabindex="0" title="Click row to expand {{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}" @endif
          >
            <td data-label="Patient" class="cell-patient">
              <div style="display:flex;align-items:center;gap:12px">
                <div style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;background:#e6f5ed">
                  @if($encounter->patient?->enrollee_photo ?? false)
                    <img src="{{ $encounter->patient->enrollee_photo }}" style="width:100%;height:100%;object-fit:cover" alt="">
                  @else
                    <span class="material-symbols-outlined" style="font-size:18px;color:#016634">person</span>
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
            <td data-label="Prescriptions">
              @if($prescriptions->isNotEmpty())
              <div style="display:flex;flex-wrap:wrap;gap:4px;justify-content:flex-end">
                @foreach($prescriptions->take(2) as $prescription)
                  @foreach($prescription->items->take(2) as $item)
                  <span style="display:inline-flex;padding:2px 8px;border-radius:12px;font-size:10px;font-weight:600;background:#f1f5f9;color:#475569">{{ $item->drug->name ?? 'Drug' }}</span>
                  @endforeach
                  @if($prescription->items->count() > 2)
                  <span style="font-size:10px;color:#94a3b8;padding:2px 4px">+{{ $prescription->items->count() - 2 }}</span>
                  @endif
                @endforeach
              </div>
              @else <span style="color:#94a3b8;font-size:12px">No prescriptions</span> @endif
            </td>
            <td data-label="Prescribed By" style="font-size:12px;color:#64748b">{{ $consultation?->doctor?->name ?? 'N/A' }}</td>
            <td data-label="Wait">
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:{{ $waitMinutes > 90 ? '#fee2e2' : ($waitMinutes > 45 ? '#fef3c7' : '#f1f5f9') }};color:{{ $waitMinutes > 90 ? '#991b1b' : ($waitMinutes > 45 ? '#92400e' : '#475569') }}">{{ $startTime->diffForHumans(null, true) }}</span>
            </td>
            <td data-label="Action" class="cell-actions" style="text-align:center">
              <a href="{{ route('doctor.consultation.start', $encounter) }}" style="display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:transparent;border:1.5px solid #e2e8f0;color:#64748b;text-decoration:none">
                <span class="material-symbols-outlined" style="font-size:14px">visibility</span> View
              </a>
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="6" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#64748b;opacity:.4">medication</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No Patients Awaiting Pharmacy</h5>
          <p style="color:#94a3b8;font-size:13px">No patients are currently waiting for medications.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>
