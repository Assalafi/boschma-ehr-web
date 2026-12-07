@extends('layouts.app')
@section('title', 'Patient Queue')
@section('content')

<style>
:root { --doc-primary: #016634; --doc-primary-dark: #01552b; --doc-primary-light: #e6f5ed; --doc-border: #e2e8f0; --bs-primary:#016634; --bs-primary-rgb:1,102,52; }
.doc-page { font-size: 14px; }
.doc-header { background: linear-gradient(135deg, var(--doc-primary-dark), var(--doc-primary)); border-radius: 16px; padding: 20px 28px; color: #fff; margin-bottom: 24px; }
.doc-header h4 { font-weight: 700; letter-spacing: -0.3px;color:#fff }
.doc-card { background: #fff; border-radius: 14px; border: 1px solid var(--doc-border); box-shadow: 0 1px 3px rgba(0,0,0,.04); overflow: hidden; }
.doc-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
.doc-badge-red { background: #fee2e2; color: #991b1b; }
.doc-badge-amber { background: #fef3c7; color: #92400e; }
.doc-badge-green { background: #dcfce7; color: #166534; }
.doc-btn { display: inline-flex; align-items: center; gap: 5px; padding: 7px 14px; border-radius: 8px; font-size: 12px; font-weight: 600; border: none; cursor: pointer; transition: all .15s; text-decoration: none; }
.doc-btn-primary { background: var(--doc-primary); color: #fff; }
.doc-btn-primary:hover { background: var(--doc-primary-dark); color: #fff; }
.doc-btn-outline { background: transparent; border: 1.5px solid var(--doc-border); color: #64748b; }
.doc-btn-outline:hover { border-color: #cbd5e1; background: #f8fafc; color: #475569; }
.queue-tabs { display: flex; gap: 0; border-bottom: 2px solid var(--doc-border); padding: 0 4px; overflow-x: auto; }
.queue-tab { padding: 12px 18px; font-size: 13px; font-weight: 500; color: #64748b; cursor: pointer; border: none; background: none; white-space: nowrap; display: flex; align-items: center; gap: 6px; border-bottom: 2px solid transparent; margin-bottom: -2px; transition: all .15s; }
.queue-tab:hover { color: var(--doc-primary); }
.queue-tab.active { color: var(--doc-primary); font-weight: 700; border-bottom-color: var(--doc-primary); }
.queue-tab .tab-count { padding: 1px 8px; border-radius: 10px; font-size: 10px; font-weight: 700; }
.tab-toolbar { display:flex; align-items:center; gap:10px; padding:12px 20px; border-bottom:1px solid #f1f5f9; flex-wrap:wrap; background:#fafcfb; }
.tab-search-wrap { position:relative; min-width:200px; max-width:320px; flex-shrink:0; }
.tab-search-wrap .material-symbols-outlined { position:absolute; left:10px; top:50%; transform:translateY(-50%); font-size:18px; color:#94a3b8; pointer-events:none; }
.tab-search-input { width:100%; padding:7px 12px 7px 34px; border:1.5px solid var(--doc-border); border-radius:8px; font-size:13px; background:#fff; }
.tab-search-input:focus { border-color:var(--doc-primary); outline:none; box-shadow:0 0 0 3px rgba(1,102,52,.1); }
.tab-filter { padding:6px 10px; border:1.5px solid var(--doc-border); border-radius:7px; font-size:12px; color:#475569; background:#fff; cursor:pointer; }
.tab-filter:focus { border-color:var(--doc-primary); outline:none; }
.tab-info { font-size:12px; color:#64748b; white-space:nowrap; }
.tab-body { min-height:200px; position:relative; }
.tab-body.loading { opacity:.5; pointer-events:none; }
.tab-body.loading::after { content:''; position:absolute; top:50%; left:50%; width:28px; height:28px; margin:-14px; border:3px solid var(--doc-border); border-top-color:var(--doc-primary); border-radius:50%; animation:spin .6s linear infinite; }
@keyframes spin { to { transform:rotate(360deg) } }
.tab-pagination { display:flex; align-items:center; justify-content:center; gap:4px; padding:12px 20px; border-top:1px solid #f1f5f9; }
.tab-page-btn { display:inline-flex; align-items:center; justify-content:center; min-width:32px; height:32px; padding:0 8px; border:1.5px solid var(--doc-border); border-radius:6px; font-size:12px; font-weight:600; color:#475569; background:#fff; cursor:pointer; transition:all .15s; }
.tab-page-btn:hover { border-color:#cbd5e1; background:#f8fafc; }
.tab-page-btn.active { background:var(--doc-primary); border-color:var(--doc-primary); color:#fff; }
.tab-page-btn:disabled { opacity:.4; cursor:not-allowed; }
.doc-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.doc-table { width: 100%; border-collapse: separate; border-spacing: 0; }
.doc-table thead th { background: #f8fafc; padding: 10px 14px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: #64748b; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
.doc-table tbody td { padding: 12px 14px; font-size: 13px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.doc-table tbody tr.patient-group-row:hover { background: #f8fafb !important; }
.doc-table tbody tr.patient-group-row.has-older { cursor: pointer; transition: background .15s ease; }
.doc-table tbody tr.patient-group-row.has-older:hover { background: #f0fdf4 !important; }
.doc-table tbody tr.patient-group-row.has-older.is-open { background: #ecfdf5 !important; }
.doc-table tbody tr.patient-group-row.has-older.is-open td:first-child { border-left: 3px solid var(--doc-primary); }
.accordion-cue { display: inline-flex; align-items: center; gap: 3px; font-size: 11px; font-weight: 600; color: var(--doc-primary); margin-top: 2px; }
.accordion-chevron { font-size: 16px; color: var(--doc-primary); transition: transform .2s ease; }
.doc-table tbody tr.patient-group-row.is-open .accordion-chevron { transform: rotate(180deg); }
.older-encounter-row { display: none; background: #f8fafc !important; }
.older-encounter-row.is-expanded { display: table-row; background: #f8fafc !important; }
.older-encounter-row:hover { background: #f1f5f9 !important; }
.older-encounter-row td:first-child { border-left: 3px solid var(--doc-primary); }
.older-encounter-row.older-last-row td { border-bottom: 2px solid #cbd5e1; }
.older-visit-tag { display: inline-flex; align-items: center; gap: 3px; padding: 2px 7px; border-radius: 6px; font-size: 10px; font-weight: 600; background: #e2e8f0; color: #475569; margin-top: 3px; }
.doc-btn-noshow { display: inline-flex; align-items: center; gap: 4px; padding: 6px 10px; border-radius: 8px; font-size: 12px; font-weight: 600; background: #fee2e2; color: #991b1b; border: none; cursor: pointer; transition: background .15s; text-decoration: none; }
.doc-btn-noshow:hover { background: #fecaca; color: #7f1d1d; }
@media (max-width: 991.98px) {
  .doc-table thead th, .doc-table tbody td { padding: 10px 10px; }
  .queue-tabs { -webkit-overflow-scrolling: touch; }
}
@media (max-width: 767.98px) {
  .doc-header { padding: 16px 18px; margin-bottom: 16px; }
  .tab-toolbar { padding: 12px 14px; }
  .tab-search-wrap { max-width: 100%; width: 100%; }
  .tab-filter { flex: 1 1 auto; min-width: 120px; }
  .doc-table-wrap { overflow-x: visible; }
  .doc-table, .doc-table tbody { display: block; width: 100%; }
  .doc-table thead { display: none; }
  .doc-table tbody tr.patient-group-row { display: block; border: 1px solid #e2e8f0; border-radius: 12px; margin: 10px 12px; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.03); overflow: hidden; }
  .doc-table tbody tr.patient-group-row.is-open { border-color: var(--doc-primary); border-bottom-left-radius: 0; border-bottom-right-radius: 0; margin-bottom: 0; }
  .doc-table tbody tr.older-encounter-row.is-expanded { display: block; margin: 0 12px; border: 1px solid #cbd5e1; border-top: none; border-left: 3px solid var(--doc-primary); border-radius: 0; background: #f8fafc !important; overflow: hidden; }
  .doc-table tbody tr.older-encounter-row.is-expanded.older-last-row { border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; margin-bottom: 10px; }
  .doc-table tbody tr.empty-row { display: block; }
  .doc-table tbody td { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 9px 14px; border-bottom: 1px solid #f1f5f9; text-align: right !important; max-width: none !important; width: 100%; }
  .doc-table tbody td::before { content: attr(data-label); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: #64748b; text-align: left; flex-shrink: 0; }
  .doc-table tbody td.cell-patient { background: #fafcfb; justify-content: flex-start; text-align: left !important; border-bottom: 1px solid #e2e8f0; }
  .doc-table tbody td.cell-patient::before { display: none; }
  .doc-table tbody td.cell-actions { justify-content: flex-end; flex-wrap: wrap; border-bottom: none; background: #fafcfb; }
  .doc-table tbody td.cell-actions::before { display: none; }
  .doc-table tbody td.empty-cell { display: block; text-align: center !important; border-bottom: none; }
  .doc-table tbody td.empty-cell::before { display: none; }
}
</style>

<div class="doc-page">

{{-- Header --}}
<div class="doc-header d-flex justify-content-between align-items-center flex-wrap gap-3">
  <div>
    <nav style="--bs-breadcrumb-divider: '/'" class="mb-2">
      <ol class="breadcrumb mb-0" style="font-size:12px">
        <li class="breadcrumb-item"><a href="{{ route('doctor.dashboard') }}" style="color:rgba(255,255,255,.7)">Doctor Station</a></li>
        <li class="breadcrumb-item active" style="color:#fff">Patient Queue</li>
      </ol>
    </nav>
    <h4 class="mb-0">Patient Queue</h4>
  </div>
  <a href="{{ route('doctor.dashboard') }}" class="doc-btn doc-btn-outline" style="border-color:rgba(255,255,255,.3);color:#fff">
    <span class="material-symbols-outlined" style="font-size:15px">arrow_back</span> Dashboard
  </a>
</div>

{{-- Tabbed Card --}}
<div class="doc-card">
  <div class="queue-tabs" role="tablist">
    <button class="queue-tab active" data-tab="triaged" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">people</span> Awaiting
      <span class="tab-count" data-count="triaged" style="background:#fee2e2;color:#dc2626">{{ $counts['triaged'] }}</span>
    </button>
    <button class="queue-tab" data-tab="inConsultation" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">medical_services</span> In Consultation
      <span class="tab-count" data-count="inConsultation" style="background:#dbeafe;color:#2563eb">{{ $counts['inConsultation'] }}</span>
    </button>
    <button class="queue-tab" data-tab="awaitingLab" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">science</span> Lab Results
      <span class="tab-count" data-count="awaitingLab" style="background:#fef3c7;color:#d97706">{{ $counts['awaitingLab'] }}</span>
    </button>
    <button class="queue-tab" data-tab="awaitingPharmacy" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">medication</span> Pharmacy
      <span class="tab-count" data-count="awaitingPharmacy" style="background:#f1f5f9;color:#475569">{{ $counts['awaitingPharmacy'] }}</span>
    </button>
    <button class="queue-tab" data-tab="admitted" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">local_hospital</span> Admitted
      <span class="tab-count" data-count="admitted" style="background:#e0e7ff;color:#4f46e5">{{ $counts['admitted'] }}</span>
    </button>
    <button class="queue-tab" data-tab="referred" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">arrow_forward</span> Referred
      <span class="tab-count" data-count="referred" style="background:#fef3e8;color:#e67e22">{{ $counts['referred'] }}</span>
    </button>
    <button class="queue-tab" data-tab="rejected" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">cancel</span> Rejected
      <span class="tab-count" data-count="rejected" style="background:#fee2e2;color:#b91c1c">{{ $counts['rejected'] }}</span>
    </button>
    <button class="queue-tab" data-tab="followUp" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">event</span> Follow-up
      <span class="tab-count" data-count="followUp" style="background:#fef3c7;color:#d97706">{{ $counts['followUp'] }}</span>
    </button>
    <button class="queue-tab" data-tab="completedToday" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">check_circle</span> Completed
      <span class="tab-count" data-count="completedToday" style="background:#dcfce7;color:#059669">{{ $counts['completedToday'] }}</span>
    </button>
    <button class="queue-tab" data-tab="noShow" type="button">
      <span class="material-symbols-outlined" style="font-size:16px">person_off</span> No Show
      <span class="tab-count" data-count="noShow" style="background:#fee2e2;color:#ef4444">{{ $counts['noShow'] }}</span>
    </button>
  </div>

  {{-- TRIAGED filters --}}
  <div class="tab-toolbar" data-toolbar="triaged">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient name or ID...">
    </div>
    <select class="tab-filter" data-filter="priority"><option value="">All Priorities</option><option value="Red">Critical</option><option value="Yellow">Urgent</option><option value="Green">Normal</option></select>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="triaged"></span>
  </div>

  {{-- IN CONSULTATION filters --}}
  <div class="tab-toolbar" data-toolbar="inConsultation" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient, ID, or doctor...">
    </div>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="inConsultation"></span>
  </div>

  {{-- LAB filters --}}
  <div class="tab-toolbar" data-toolbar="awaitingLab" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient, ID, or order...">
    </div>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="awaitingLab"></span>
  </div>

  {{-- PHARMACY filters --}}
  <div class="tab-toolbar" data-toolbar="awaitingPharmacy" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient, ID, or drug...">
    </div>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="awaitingPharmacy"></span>
  </div>

  {{-- ADMITTED filters --}}
  <div class="tab-toolbar" data-toolbar="admitted" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient, ID, or ward...">
    </div>
    <select class="tab-filter" data-filter="ward"><option value="">All Wards</option>@foreach($wards as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="admitted"></span>
  </div>

  {{-- REFERRED filters --}}
  <div class="tab-toolbar" data-toolbar="referred" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient, ID, or facility...">
    </div>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="referred"></span>
  </div>

  {{-- REJECTED filters --}}
  <div class="tab-toolbar" data-toolbar="rejected" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient, ID, or rejection reason...">
    </div>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="rejected"></span>
  </div>

  {{-- FOLLOW-UP filters --}}
  <div class="tab-toolbar" data-toolbar="followUp" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient, ID, or follow-up date...">
    </div>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="followUp"></span>
  </div>

  {{-- COMPLETED filters --}}
  <div class="tab-toolbar" data-toolbar="completedToday" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient, ID, or outcome...">
    </div>
    <label style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:4px">From <input type="date" class="tab-filter" data-filter="date_from" value="{{ date('Y-m-d', strtotime('-1 year')) }}"></label>
    <label style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:4px">To <input type="date" class="tab-filter" data-filter="date_to" value="{{ date('Y-m-d') }}"></label>
    <select class="tab-filter" data-filter="doctor"><option value="">All Doctors</option>@foreach($doctors as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="completedToday"></span>
  </div>

  {{-- NO SHOW filters --}}
  <div class="tab-toolbar" data-toolbar="noShow" style="display:none">
    <div class="tab-search-wrap">
      <span class="material-symbols-outlined">search</span>
      <input type="text" class="tab-search-input" data-filter="search" placeholder="Search patient name or ID...">
    </div>
    <select class="tab-filter" data-filter="program"><option value="">All Programs</option>@foreach($programs as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
    <select class="tab-filter" data-filter="per_page"><option value="15">15 / page</option><option value="25">25</option><option value="50">50</option></select>
    <span class="tab-info" data-info="noShow"></span>
  </div>

  {{-- Tab body + pagination --}}
  <div class="tab-body" id="tabBody"></div>
  <div class="tab-pagination" id="tabPagination"></div>
</div>

{{-- No Show Confirmation Modal --}}
<div class="modal fade" id="noShowModal" tabindex="-1" aria-labelledby="noShowModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px;border:none;box-shadow:0 20px 60px rgba(0,0,0,.15)">
      <div class="modal-header border-0 pb-0" style="padding:24px 24px 12px">
        <div class="d-flex align-items-center gap-3">
          <div style="width:48px;height:48px;border-radius:12px;background:#fee2e2;display:flex;align-items:center;justify-content:center;flex-shrink:0">
            <span class="material-symbols-outlined" style="color:#ef4444;font-size:24px">person_off</span>
          </div>
          <div>
            <h5 class="modal-title fw-bold mb-0" id="noShowModalLabel" style="font-size:16px;color:#1e293b">Mark as No Show?</h5>
            <p class="mb-0" style="font-size:12px;color:#64748b">This will move the encounter to the No Show tab</p>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" style="padding:16px 24px 8px">
        <div style="background:#fff8f8;border:1px solid #fecaca;border-radius:10px;padding:14px 16px;font-size:13px;color:#7f1d1d">
          <strong id="noShowPatientName"></strong>
          <span id="noShowVisitDate" style="color:#991b1b"></span>
          did not report for consultation.
          The encounter will be marked as <strong>No Show (Cancelled)</strong> and will no longer appear in the active queue.
        </div>
      </div>
      <div class="modal-footer border-0" style="padding:16px 24px 24px;gap:8px">
        <button type="button" class="doc-btn doc-btn-outline" data-bs-dismiss="modal">Cancel</button>
        <form id="noShowForm" method="POST">
          @csrf
          <input type="hidden" name="return_tab" id="noShowReturnTab" value="triaged">
          <button type="submit" class="doc-btn" style="background:#ef4444;color:#fff">
            <span class="material-symbols-outlined" style="font-size:16px">person_off</span>
            Confirm No Show
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

</div>
<script>
var QUEUE_URL = "{{ route('doctor.queue.tab') }}";
</script>
<script src="{{ asset('js/queue-tabs.js') }}"></script>
@endsection
