<div class="doc-table-wrap">
  <table class="doc-table">
    <thead>
      <tr>
        <th>Patient</th>
        <th>ID</th>
        <th>Program</th>
        <th>Ward / Bed</th>
        <th>Admission Type</th>
        <th>Admitted By</th>
        <th>Admission Date</th>
        <th style="text-align:center">Actions</th>
      </tr>
    </thead>
    <tbody>
      @forelse($patientGroups as $group)
        @php
          $groupId = 'admitted-' . $group->patient_id;
          $olderCount = $group->older->count();
          $rows = collect([$group->primary])->concat($group->older);
        @endphp
        @foreach($rows as $rowIdx => $enc)
          @php
            $isOlder = $rowIdx > 0;
            $isLastOlder = $isOlder && ($rowIdx === $rows->count() - 1);
            $patient = $enc->patient;
            $admission = $enc->admission;
            $patientName = $patient?->enrollee_name ?? 'Unknown';
            $visitDateLabel = $enc->visit_date?->format('d M Y, H:i') ?? $enc->created_at->format('d M Y, H:i');
            $admType = $admission?->admission_type;
            $admBg = $admType === 'emergency' ? '#fee2e2' : ($admType === 'elective' ? '#dbeafe' : '#fef3c7');
            $admFg = $admType === 'emergency' ? '#991b1b' : ($admType === 'elective' ? '#1e40af' : '#92400e');
          @endphp
          <tr
            class="{{ $isOlder ? ('older-encounter-row' . ($isLastOlder ? ' older-last-row' : '')) : ('patient-group-row' . ($olderCount > 0 ? ' has-older' : '')) }}"
            @if($isOlder) data-group-child="{{ $groupId }}" @elseif($olderCount > 0) data-accordion-row="{{ $groupId }}" aria-expanded="false" tabindex="0" title="Click row to expand {{ $olderCount }} older {{ Str::plural('visit', $olderCount) }}" @endif
          >
            <td data-label="Patient" class="cell-patient">
              <div style="display:flex;align-items:center;gap:12px">
                @if($patient?->enrollee_photo ?? false)
                  <img src="{{ $patient->enrollee_photo }}" style="width:40px;height:40px;border-radius:10px;object-fit:cover;flex-shrink:0" alt="">
                @else
                  <div style="width:40px;height:40px;border-radius:10px;background:#e0e7ff;color:#4f46e5;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-weight:700;font-size:13px">
                    {{ strtoupper(substr($patientName, 0, 1)) }}
                  </div>
                @endif
                <div>
                  <div style="font-weight:600;color:#1e293b;font-size:13px">{{ $patientName }}</div>
                  <div style="font-size:11px;color:#94a3b8">{{ $patient?->enrollee_gender ?? '' }}{{ $patient?->enrollee_dob ? ', ' . \Carbon\Carbon::parse($patient->enrollee_dob)->age . 'y' : '' }}</div>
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
            <td data-label="ID">
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#f1f5f9;color:#475569">{{ $patient?->enrollee_number ?? '-' }}</span>
            </td>
            <td data-label="Program">
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#f1f5f9;color:#475569">{{ $enc->program?->name ?? '-' }}</span>
            </td>
            <td data-label="Ward / Bed">
              @if($admission)
                <div>
                  <div style="font-weight:600;font-size:12px;color:#1e293b">{{ $admission->ward?->name ?? '-' }}</div>
                  <div style="font-size:11px;color:#64748b">Bed: {{ $admission->bed?->name ?? 'Not assigned' }}</div>
                </div>
              @else
                <span style="color:#94a3b8;font-size:12px">-</span>
              @endif
            </td>
            <td data-label="Admission Type">
              <span style="display:inline-flex;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:{{ $admBg }};color:{{ $admFg }}">
                {{ ucfirst($admType ?? '-') }}
              </span>
            </td>
            <td data-label="Admitted By" style="font-size:12px;color:#64748b">
              {{ $admission?->admittedBy?->name ?? '-' }}
            </td>
            <td data-label="Admission Date" style="font-size:12px;color:#64748b">
              {{ $admission?->admission_date?->format('M j, Y H:i') ?? '-' }}
            </td>
            <td data-label="Actions" class="cell-actions" style="text-align:center">
              <div style="display:inline-flex;gap:6px;justify-content:center;flex-wrap:wrap">
                @if($enc->consultations->first())
                  <a href="{{ route('doctor.consultation.show', $enc->consultations->first()->id) }}" class="btn btn-outline-primary btn-sm" title="View Consultation">
                    <span class="material-symbols-outlined" style="font-size:16px">visibility</span>
                  </a>
                  <a href="{{ route('doctor.consultation.start', $enc->id) }}?continue=1" class="btn btn-success btn-sm" title="Continue Consultation">
                    <span class="material-symbols-outlined" style="font-size:16px">play_arrow</span> Continue
                  </a>
                @endif
                @if($admission)
                  <button type="button" class="btn btn-outline-info btn-sm" onclick="manageAdmission('{{ $enc->id }}', '{{ $admission->id }}')" title="Manage Admission">
                    <span class="material-symbols-outlined" style="font-size:16px">bed</span>
                  </button>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      @empty
      <tr class="empty-row">
        <td colspan="8" class="empty-cell" style="text-align:center;padding:48px 20px">
          <span class="material-symbols-outlined" style="font-size:52px;color:#4f46e5;opacity:.35">local_hospital</span>
          <h5 style="font-weight:700;color:#1e293b;margin-top:10px;font-size:15px">No Admitted Patients</h5>
          <p style="color:#94a3b8;font-size:13px">No admitted patients found.</p>
        </td>
      </tr>
      @endforelse
    </tbody>
  </table>
</div>

<script>
function manageAdmission(encounterId, admissionId) {
  console.log('Manage admission:', encounterId, admissionId);
}
</script>
