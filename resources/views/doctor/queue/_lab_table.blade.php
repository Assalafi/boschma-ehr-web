<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th>Patient</th>
        <th>Program</th>
        <th>Tests Ordered</th>
        <th>Order No.</th>
        <th>Ordered By</th>
        <th>Wait</th>
        <th style="text-align:center">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $group)
        @php
          $groupId = 'lab-' . $group->patient_id;
          $olderCount = $group->older->count();
          $rows = collect([$group->primary])->concat($group->older);
        @endphp
        @foreach($rows as $rowIdx => $encounter)
          @php
            $isOlder = $rowIdx > 0;
            $isLastOlder = $isOlder && ($rowIdx === $rows->count() - 1);
            $order = \App\Models\ServiceOrder::where('encounter_id', $encounter->id)->first();
            $hasResults = false;
            if ($order) {
                $orderItems = \App\Models\ServiceOrderItem::where('service_order_id', $order->id)
                    ->join('service_items', 'service_order_items.service_item_id', '=', 'service_items.id')
                    ->select('service_items.name', 'service_order_items.status', 'service_order_items.id')
                    ->get();
                $hasResults = $orderItems->contains('status', 'completed');
            } else {
                $orderItems = collect();
            }
            $startTime = $order?->created_at ?? $encounter->updated_at;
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
            <td data-label="Tests Ordered">
              @if($orderItems->isNotEmpty())
              <div style="display:flex;flex-wrap:wrap;gap:4px;justify-content:flex-end">
                @foreach($orderItems->take(3) as $item)
                  @if($item->status === 'completed')
                  <a href="{{ route('doctor.lab-results.view', $order->id) }}" style="display:inline-flex;align-items:center;gap:3px;padding:2px 8px;border-radius:12px;font-size:10px;font-weight:600;background:#dcfce7;color:#166534;text-decoration:none">
                    {{ $item->name }} <span class="material-symbols-outlined" style="font-size:10px">check_circle</span>
                  </a>
                  @else
                  <span style="display:inline-flex;padding:2px 8px;border-radius:12px;font-size:10px;font-weight:600;background:#fef3c7;color:#92400e">{{ $item->name }}</span>
                  @endif
                @endforeach
                @if($orderItems->count() > 3)
                <span style="font-size:10px;color:#94a3b8;padding:2px 4px">+{{ $orderItems->count() - 3 }} more</span>
                @endif
              </div>
              @else <span style="color:#94a3b8;font-size:12px">No tests</span> @endif
            </td>
            <td data-label="Order No.">
              @if($order)
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#dbeafe;color:#1e40af">{{ $order->order_number }}</span>
              @else <span style="color:#94a3b8;font-size:12px">N/A</span> @endif
            </td>
            <td data-label="Ordered By" style="font-size:12px;color:#64748b">{{ $order?->orderedBy?->name ?? 'N/A' }}</td>
            <td data-label="Wait">
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:{{ $waitMinutes > 120 ? '#fee2e2' : ($waitMinutes > 60 ? '#fef3c7' : '#f1f5f9') }};color:{{ $waitMinutes > 120 ? '#991b1b' : ($waitMinutes > 60 ? '#92400e' : '#475569') }}">{{ $startTime->diffForHumans(null, true) }}</span>
            </td>
            <td data-label="Action" class="cell-actions" style="text-align:center">
              <div style="display:inline-flex;gap:6px;justify-content:center;flex-wrap:wrap">
                @if($hasResults && $order)
                <a href="{{ route('doctor.lab-results.view', $order->id) }}" style="display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:#059669;color:#fff;text-decoration:none">
                  <span class="material-symbols-outlined" style="font-size:14px">science</span> Results
                </a>
                @endif
                <a href="{{ route($hasResults ? 'doctor.consultation.start.step' : 'doctor.consultation.start', $hasResults ? [$encounter, 3] : $encounter) }}" style="display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;background:transparent;border:1.5px solid #e2e8f0;color:#64748b;text-decoration:none">
                  <span class="material-symbols-outlined" style="font-size:14px">{{ $hasResults ? 'play_arrow' : 'visibility' }}</span> {{ $hasResults ? 'Continue' : 'View' }}
                </a>
              </div>
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="7" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#d97706;opacity:.4">science</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No Patients Awaiting Lab</h5>
          <p style="color:#94a3b8;font-size:13px">No patients are currently waiting for lab results.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>
