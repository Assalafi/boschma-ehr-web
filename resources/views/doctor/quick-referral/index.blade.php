@extends('layouts.app')
@section('title', 'Quick Referral')
@section('content')

<style>
:root { --qr-primary: #016634; --qr-dark: #01552b; --qr-light: #e6f5ed; --qr-border: #e2e8f0; --qr-refer: #e67e22; }
.qr-page { font-size: 14px; }
.qr-header { background: linear-gradient(135deg, var(--qr-dark), var(--qr-primary)); border-radius: 16px; padding: 22px 26px; color: #fff; margin-bottom: 18px; }
.qr-header h4 { font-weight: 700; color: #fff; margin-bottom: 4px; }
.qr-nav { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 6px; margin-bottom: 18px; -webkit-overflow-scrolling: touch; }
.qr-nav-pill { display: inline-flex; align-items: center; gap: 6px; padding: 7px 13px; border-radius: 999px; background: #fff; border: 1px solid var(--qr-border); color: #475569; font-size: 12px; font-weight: 600; white-space: nowrap; text-decoration: none; transition: all .15s; }
.qr-nav-pill:hover { border-color: var(--qr-primary); color: var(--qr-primary); background: var(--qr-light); }
.qr-card { background: #fff; border: 1px solid var(--qr-border); border-radius: 14px; margin-bottom: 18px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,.03); }
.qr-card-header { background: #f0f9f6; border-bottom: 1px solid #e0f0eb; padding: 13px 18px; font-weight: 700; color: var(--qr-primary); display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.qr-card-header.refer-hdr { background: #fff7ed; border-bottom-color: #fed7aa; color: #c2410c; }
.qr-card-body { padding: 18px; }
.qr-step-num { width: 24px; height: 24px; border-radius: 50%; background: var(--qr-primary); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; flex-shrink: 0; }
.qr-card-header.refer-hdr .qr-step-num { background: var(--qr-refer); }
.icd-chip { display: inline-flex; align-items: center; background: #e6f5ed; color: #016634; border-radius: 20px; padding: 4px 12px; font-size: 12.5px; gap: 6px; margin: 3px; }
.icd-chip .remove { cursor: pointer; font-weight: 700; opacity: .65; }
.icd-chip .remove:hover { opacity: 1; }
.inv-item { border: 1px solid #e2e8f0; border-radius: 10px; padding: 11px 14px; margin-bottom: 8px; cursor: pointer; transition: all .15s; display: flex; align-items: center; gap: 10px; background: #fff; }
.inv-item:hover { border-color: var(--qr-primary); }
.inv-item.selected { border-color: var(--qr-primary); background: #f0f9f6; }
.inv-item.secondary.selected { border-color: #e67e22; background: #fef9f0; }
.inv-item.tertiary.selected { border-color: #5c6bc0; background: #f5f5fe; }
.inv-check { width: 18px; height: 18px; border: 2px solid #cbd5e1; border-radius: 4px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; }
.inv-item.selected .inv-check { background: var(--qr-primary); border-color: var(--qr-primary); color: #fff; }
.inv-item.secondary.selected .inv-check { background: #e67e22; border-color: #e67e22; color: #fff; }
.inv-item.tertiary.selected .inv-check { background: #5c6bc0; border-color: #5c6bc0; color: #fff; }
.search-results-box { border: 1px solid var(--qr-border); border-radius: 10px; max-height: 280px; overflow-y: auto; background: #fff; box-shadow: 0 8px 24px rgba(15,23,42,.08); }
.search-result-row { padding: 10px 14px; border-bottom: 1px solid #f1f5f9; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 12px; transition: background .1s; }
.search-result-row:last-child { border-bottom: none; }
.search-result-row:hover { background: #f0f9f6; }
.prio-pill { cursor: pointer; padding: 7px 14px; border-radius: 8px; border: 1.5px solid #e2e8f0; font-size: 12.5px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; background: #fff; transition: all .15s; }
.prio-pill.active-green { background: #dcfce7; border-color: #16a34a; color: #166534; }
.prio-pill.active-yellow { background: #fef3c7; border-color: #d97706; color: #92400e; }
.prio-pill.active-red { background: #fee2e2; border-color: #dc2626; color: #991b1b; }
.qr-page input.form-control,
.qr-page select.form-select { height: 44px; min-height: 44px; padding-top: 8px; padding-bottom: 8px; font-size: 14px; line-height: 1.5; }
.qr-page .input-group-text { height: 44px; min-height: 44px; }
@media (max-width: 767.98px) {
  .qr-header { padding: 16px 18px; border-radius: 12px; }
  .qr-card-body { padding: 14px; }
  .qr-card-header { padding: 12px 14px; }
}
</style>

<div class="qr-page">
  <div class="qr-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
      <nav style="--bs-breadcrumb-divider: '/'" class="mb-2">
        <ol class="breadcrumb mb-0" style="font-size:12px">
          <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" style="color:rgba(255,255,255,.75)">Dashboard</a></li>
          <li class="breadcrumb-item active" style="color:#fff">Quick Referral</li>
        </ol>
      </nav>
      <h4 class="d-flex align-items-center gap-2">
        <span class="material-symbols-outlined">arrow_forward</span>
        Patient Referral
      </h4>
      <p class="mb-0" style="font-size:13px;color:rgba(255,255,255,.82)">
        Register patient, record triage vital signs, complete clinical assessment &amp; diagnoses, and refer.
      </p>
    </div>
    <a href="{{ route('dashboard') }}" class="btn btn-sm" style="border:1px solid rgba(255,255,255,.35);color:#fff;border-radius:8px;padding:7px 14px;font-weight:600">
      <span class="material-symbols-outlined align-middle me-1" style="font-size:16px">arrow_back</span> Dashboard
    </a>
  </div>

  {{-- Section Jump Pills --}}
  <div class="qr-nav">
    <a href="#sec-register" class="qr-nav-pill"><span class="material-symbols-outlined" style="font-size:15px">person_add</span>1. Register</a>
    <a href="#sec-triage" class="qr-nav-pill"><span class="material-symbols-outlined" style="font-size:15px">monitor_heart</span>2. Vital Signs</a>
    <a href="#sec-assessment" class="qr-nav-pill"><span class="material-symbols-outlined" style="font-size:15px">stethoscope</span>3. Assessment</a>
    <a href="#sec-prov-dx" class="qr-nav-pill"><span class="material-symbols-outlined" style="font-size:15px">diagnosis</span>4. Provisional Dx</a>
    <a href="#sec-investigations" class="qr-nav-pill"><span class="material-symbols-outlined" style="font-size:15px">science</span>5. Investigations</a>
    <a href="#sec-conf-dx" class="qr-nav-pill"><span class="material-symbols-outlined" style="font-size:15px">verified</span>6. Confirmed Dx</a>
    <a href="#sec-refer" class="qr-nav-pill" style="border-color:#fed7aa;color:#c2410c"><span class="material-symbols-outlined" style="font-size:15px">arrow_forward</span>7. Refer</a>
  </div>

  <form id="quickReferralForm" onsubmit="return false;">
    @csrf

    {{-- 1. PATIENT REGISTRATION --}}
    <div class="qr-card" id="sec-register">
      <div class="qr-card-header">
        <span class="qr-step-num">1</span>
        <span class="material-symbols-outlined" style="font-size:20px">person_search</span>
        Patient Registration
      </div>
      <div class="qr-card-body">
        <input type="hidden" name="enrollee_type" id="enrolleeType" value="">
        <input type="hidden" name="enrollee_id" id="enrolleeId" value="">

        <div id="patientSearchBlock">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <label class="form-label small fw-semibold text-muted mb-0">Search Beneficiary / Dependant <span class="text-danger">*</span></label>
            @if($isSuperAdmin)
              <label class="form-check form-check-inline mb-0 small text-muted" style="cursor:pointer">
                <input type="checkbox" class="form-check-input" id="searchAllFacilities" checked>
                <span>Search across all facilities</span>
              </label>
            @endif
          </div>
          <div class="input-group">
            <span class="input-group-text border-0 bg-light"><span class="material-symbols-outlined" style="font-size:19px;color:#016634">search</span></span>
            <input type="text" id="beneficiarySearchInput" class="form-control border-0 bg-light" placeholder="Type name, BOSCHMA No., NIN, or phone (min 2 characters)..." autocomplete="off">
            <span class="input-group-text border-0 bg-light" id="beneficiarySearchSpinner" style="display:none">
              <span class="spinner-border spinner-border-sm text-success"></span>
            </span>
          </div>
          <div id="beneficiarySearchResults" class="search-results-box mt-2" style="display:none"></div>
        </div>

        <div id="selectedPatientCard" class="p-3 rounded-3 mb-3" style="display:none;background:#f0f9f6;border:1.5px solid #016634">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-3">
              <div id="selPatAvatar" style="width:46px;height:46px;border-radius:12px;background:#dcfce7;color:#016634;display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0">
                <span class="material-symbols-outlined">person</span>
              </div>
              <div>
                <div class="fw-bold" id="selPatName" style="font-size:15px;color:#1e293b"></div>
                <div class="small text-muted" id="selPatMeta"></div>
              </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="_clearSelectedPatient()">
              <span class="material-symbols-outlined align-middle me-1" style="font-size:15px">swap_horiz</span>Change Patient
            </button>
          </div>
        </div>

        <div class="row g-3 mt-1">
          <div class="col-md-4">
            <label class="form-label small fw-semibold text-muted">Nature of Visit <span class="text-danger">*</span></label>
            <select name="nature_of_visit" id="natureOfVisit" class="form-select border-0 bg-light rounded-3" required>
              <option value="New Visit" selected>New Visit</option>
              <option value="Emergency">Emergency</option>
              <option value="Follow-up">Follow-up</option>
              <option value="Routine Check">Routine Check</option>
              <option value="Antenatal">Antenatal</option>
              <option value="Postnatal">Postnatal</option>
              <option value="Immunization">Immunization</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold text-muted">Visit Date &amp; Time <span class="text-danger">*</span></label>
            <input type="datetime-local" name="visit_date" id="visitDate" class="form-control border-0 bg-light rounded-3" value="{{ now()->format('Y-m-d\TH:i') }}" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold text-muted">Initial Reason / Chief Complaint</label>
            <input type="text" name="chief_complaint" id="chiefComplaint" class="form-control border-0 bg-light rounded-3" placeholder="Brief reason for visit...">
          </div>
        </div>
      </div>
    </div>

    {{-- 2. VITAL SIGNS (TRIAGE) --}}
    <div class="qr-card" id="sec-triage">
      <div class="qr-card-header d-flex justify-content-between">
        <div class="d-flex align-items-center gap-2">
          <span class="qr-step-num">2</span>
          <span class="material-symbols-outlined" style="font-size:20px">monitor_heart</span>
          Vital Signs (Triage)
        </div>
        <span class="badge bg-white text-dark border" id="bmiLiveBadge" style="display:none">BMI: <strong id="bmiLiveValue">--</strong></span>
      </div>
      <div class="qr-card-body">
        <div class="row g-3">
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium text-muted">Temperature (°C)</label>
            <input type="number" step="0.1" name="temperature" id="vtTemp" class="form-control border-0 bg-light rounded-3 vital-input" placeholder="36.5">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium text-muted">SpO2 (%)</label>
            <input type="number" name="spo2" id="vtSpo2" class="form-control border-0 bg-light rounded-3 vital-input" placeholder="98">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium text-muted">BP Systolic (mmHg)</label>
            <input type="number" name="blood_pressure_systolic" id="vtSys" class="form-control border-0 bg-light rounded-3 vital-input" placeholder="120">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium text-muted">BP Diastolic (mmHg)</label>
            <input type="number" name="blood_pressure_diastolic" id="vtDia" class="form-control border-0 bg-light rounded-3 vital-input" placeholder="80">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium text-muted">Pulse Rate (bpm)</label>
            <input type="number" name="pulse_rate" id="vtPulse" class="form-control border-0 bg-light rounded-3 vital-input" placeholder="72">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium text-muted">Respiration Rate (/min)</label>
            <input type="number" name="respiration_rate" id="vtResp" class="form-control border-0 bg-light rounded-3 vital-input" placeholder="16">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium text-muted">Weight (kg)</label>
            <input type="number" step="0.1" name="weight" id="vtWeight" class="form-control border-0 bg-light rounded-3 vital-input" placeholder="70.0">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium text-muted">Height (cm)</label>
            <input type="number" step="0.1" name="height" id="vtHeight" class="form-control border-0 bg-light rounded-3 vital-input" placeholder="170">
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-medium text-muted d-block">Overall Triage Priority</label>
            <input type="hidden" name="overall_priority" id="overallPriority" value="Green">
            <div class="d-flex flex-wrap gap-2">
              <button type="button" class="prio-pill active-green" data-prio="Green" onclick="_setPriority('Green', true)">
                <span class="material-symbols-outlined" style="font-size:16px">check_circle</span> Normal (Green)
              </button>
              <button type="button" class="prio-pill" data-prio="Yellow" onclick="_setPriority('Yellow', true)">
                <span class="material-symbols-outlined" style="font-size:16px">schedule</span> Urgent (Yellow)
              </button>
              <button type="button" class="prio-pill" data-prio="Red" onclick="_setPriority('Red', true)">
                <span class="material-symbols-outlined" style="font-size:16px">warning</span> Critical (Red)
              </button>
            </div>
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-medium text-muted">Triage Clinical Notes</label>
            <textarea name="triage_notes" id="triageNotes" class="form-control border-0 bg-light rounded-3" rows="2" placeholder="Additional triage observations..."></textarea>
          </div>
        </div>
      </div>
    </div>

    {{-- 3. CLINICAL ASSESSMENT --}}
    <div class="qr-card" id="sec-assessment">
      <div class="qr-card-header">
        <span class="qr-step-num">3</span>
        <span class="material-symbols-outlined" style="font-size:20px">stethoscope</span>
        Clinical Assessment
      </div>
      <div class="qr-card-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold text-muted">Past Medical History <span class="text-danger">*</span> <span class="badge ms-1" style="background:#fee2e2;color:#dc2626">Required</span></label>
          <textarea name="past_medical_history" id="pastMedicalHistory" class="form-control border-0 bg-light rounded-3" rows="2" placeholder="Chronic conditions, previous hospitalizations, surgeries, drug allergies..." required></textarea>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold text-muted">History Taking / Presenting Complaints <span class="text-danger">*</span> <span class="badge ms-1" style="background:#fee2e2;color:#dc2626">Required</span></label>
          <textarea name="presenting_complaints" id="presentingComplaints" class="form-control border-0 bg-light rounded-3" rows="3" placeholder="Describe presenting complaints, onset, duration, severity..." required></textarea>
        </div>
        <div>
          <label class="form-label small fw-semibold text-muted">Physical Examination <span class="text-danger">*</span> <span class="badge ms-1" style="background:#fee2e2;color:#dc2626">Required</span></label>
          <textarea name="physical_examination" id="physicalExamination" class="form-control border-0 bg-light rounded-3" rows="3" placeholder="Document all examination findings..." required></textarea>
        </div>
      </div>
    </div>

    {{-- 4. PROVISIONAL DIAGNOSIS --}}
    <div class="qr-card" id="sec-prov-dx">
      <div class="qr-card-header">
        <span class="qr-step-num">4</span>
        <span class="material-symbols-outlined" style="font-size:20px">diagnosis</span>
        Provisional Diagnosis (<span id="provDxNum">0</span>)
        <span class="badge ms-auto" style="background:#fee2e2;color:#dc2626">Required</span>
      </div>
      <div class="qr-card-body">
        <div id="provChips" class="mb-2"></div>
        <p class="text-muted small mb-2" id="noProvDxMsg">No provisional diagnosis selected yet.</p>
        <div id="provDxInputs"></div>
        <div class="input-group mb-2">
          <span class="input-group-text border-0 bg-light"><span class="material-symbols-outlined" style="font-size:18px;color:#016634">search</span></span>
          <input type="text" id="provDxSearch" class="form-control border-0 bg-light" placeholder="Search ICD codes or descriptions...">
        </div>
        <div id="provDxList" style="max-height:260px;overflow-y:auto"></div>
      </div>
    </div>

    {{-- 5. INVESTIGATIONS --}}
    <div class="qr-card" id="sec-investigations">
      <div class="qr-card-header">
        <span class="qr-step-num">5</span>
        <span class="material-symbols-outlined" style="font-size:20px">science</span>
        Investigations
      </div>
      <div class="qr-card-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold text-muted">Investigation Required</label>
            <select name="investigation_required" id="invReqSelect" class="form-select border-0 bg-light rounded-3">
              <option value="No" selected>No</option>
              <option value="Yes">Yes</option>
            </select>
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-semibold text-muted">Investigation Notes</label>
            <input type="text" name="investigation_note" id="invNote" class="form-control border-0 bg-light rounded-3" placeholder="Optional clinical notes for lab/radiology...">
          </div>
        </div>

        <div id="invSearchArea" style="display:none">
          <div id="invChips" class="d-flex flex-wrap gap-2 mb-2"></div>
          <div id="invInputs"></div>
          <input type="text" id="invSearch" class="form-control border-0 bg-light rounded-3 mb-2" placeholder="Search tests and services...">
          <div id="invServiceList" style="max-height:280px;overflow-y:auto;border:1px solid #e8f0ee;border-radius:10px;padding:8px">
            @php
              $allServices = collect();
              foreach ($serviceCategories as $catName => $catItems) {
                  $lower = strtolower($catName);
                  $catType = (str_contains($lower, 'laboratory') || str_contains($lower, 'haematolog') || str_contains($lower, 'hematolog'))
                      ? 'lab'
                      : (str_contains($lower, 'radiolog') ? 'rad' : 'other');
                  foreach ($catItems as $item) {
                      $item->_catName = $catName;
                      $item->_catType = $catType;
                      $allServices->push($item);
                  }
              }
            @endphp
            @foreach($allServices as $item)
              @php
                $t = $item->item_name;
                $catType = $item->_catType;
                $catName = $item->_catName;
                $typeName = $item->type_name ?? '';
                $itemClass = $catType === 'rad' ? 'inv-item secondary' : ($catType === 'other' ? 'inv-item tertiary' : 'inv-item');
                $badgeBg = $catType === 'rad' ? '#fef3e8' : ($catType === 'other' ? '#f0f0fe' : '#e8f0ee');
                $badgeColor = $catType === 'rad' ? '#e67e22' : ($catType === 'other' ? '#5c6bc0' : '#016634');
              @endphp
              <div class="{{ $itemClass }}"
                   data-s="{{ strtolower($t . ' ' . $typeName . ' ' . $catName) }}"
                   data-val="{{ $t }}"
                   data-cat="{{ $catType }}"
                   data-item-id="{{ $item->id }}"
                   onclick="_toggleInv(this)">
                <div class="inv-check"></div>
                <div class="flex-grow-1">
                  <div class="fw-medium" style="font-size:13.5px">{{ $t }}</div>
                  <div>
                    <span class="badge me-1" style="background:{{ $badgeBg }};color:{{ $badgeColor }};font-size:10px">{{ $typeName }}</span>
                    <span class="badge" style="background:#f5f5f5;color:#666;font-size:10px">{{ $catName }}</span>
                  </div>
                </div>
              </div>
            @endforeach
          </div>
        </div>
      </div>
    </div>

    {{-- 6. CONFIRMED DIAGNOSIS --}}
    <div class="qr-card" id="sec-conf-dx">
      <div class="qr-card-header">
        <span class="qr-step-num">6</span>
        <span class="material-symbols-outlined" style="font-size:20px">verified</span>
        Confirmed Diagnosis (<span id="confDxNum">0</span>)
        <span class="badge" style="background:#fee2e2;color:#dc2626">Required</span>
        <button type="button" class="btn btn-sm ms-auto" onclick="_copyProvToConf()" style="background:#fff;color:#016634;border:1px solid #bbf7d0;border-radius:8px;font-size:11.5px;font-weight:600">
          Copy from Provisional
        </button>
      </div>
      <div class="qr-card-body">
        <div id="confChips" class="mb-2"></div>
        <p class="text-muted small mb-2" id="noConfDxMsg">No confirmed diagnosis selected yet.</p>
        <div id="confDxInputs"></div>
        <div class="input-group mb-2">
          <span class="input-group-text border-0 bg-light"><span class="material-symbols-outlined" style="font-size:18px;color:#016634">search</span></span>
          <input type="text" id="confDxSearch" class="form-control border-0 bg-light" placeholder="Search ICD codes or descriptions...">
        </div>
        <div id="confDxList" style="max-height:260px;overflow-y:auto"></div>
      </div>
    </div>

    {{-- 7. REFER (NO TREATMENT) --}}
    <div class="qr-card" id="sec-refer" style="border-color:#fed7aa">
      <div class="qr-card-header refer-hdr">
        <span class="qr-step-num">7</span>
        <span class="material-symbols-outlined" style="font-size:20px">arrow_forward</span>
        Refer — Refer to another facility
      </div>
      <div class="qr-card-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold text-muted">Select Receiving Facility <span class="text-danger">*</span></label>
          <input type="text" id="facilitySearch" class="form-control border-0 bg-light rounded-3" placeholder="Search facility by name or location..." autocomplete="off">
          <input type="hidden" name="to_facility_id" id="selectedFacilityId" value="">
          <div id="facilitySelected" class="mt-2" style="display:none"></div>
          <div id="facilityList" class="search-results-box mt-2" style="display:none"></div>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold text-muted">Reason for Referral <span class="text-danger">*</span></label>
          <textarea name="reason" id="referralReason" class="form-control border-0 bg-light rounded-3" rows="3" placeholder="Why is this patient being referred..." required></textarea>
        </div>

        <div class="mb-4">
          <label class="form-label small fw-semibold text-muted">Clinical Findings</label>
          <textarea name="clinical_findings" id="referralFindings" class="form-control border-0 bg-light rounded-3" rows="2" placeholder="Summary of clinical findings..."></textarea>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 border-top">
          <button type="button" class="btn btn-outline-secondary" onclick="_resetQuickReferral()">
            <span class="material-symbols-outlined align-middle me-1" style="font-size:16px">restart_alt</span> Reset Form
          </button>
          <button type="button" id="submitQuickReferralBtn" class="btn px-4 py-2 rounded-3 fw-semibold" onclick="_submitQuickReferral()" style="background:#e67e22;color:#fff;border:none">
            <span class="material-symbols-outlined align-middle me-1" style="font-size:18px">arrow_forward</span>
            Complete &amp; Refer Patient
          </button>
        </div>
      </div>
    </div>
  </form>
</div>

{{-- Success Modal --}}
<div class="modal fade" id="quickReferralSuccessModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px;border:none;box-shadow:0 20px 60px rgba(0,0,0,.18)">
      <div class="modal-header border-0" style="background:#f0f9f6;padding:20px 24px">
        <div class="d-flex align-items-center gap-2">
          <span class="material-symbols-outlined" style="color:#016634;font-size:26px">check_circle</span>
          <h5 class="modal-title fw-bold mb-0" style="color:#016634">Referral Completed</h5>
        </div>
      </div>
      <div class="modal-body" style="padding:20px 24px">
        <p id="qrSuccessMessage" class="mb-3 fw-medium" style="color:#1e293b"></p>
        <div class="p-3 rounded-3 mb-3" style="background:#f8fafc;border:1px solid #e2e8f0;font-size:13px">
          <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted">Patient</span><strong id="qrSucPatient"></strong></div>
          <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted">BOSCHMA / File No.</span><strong id="qrSucIds"></strong></div>
          <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted">Receiving Facility</span><strong id="qrSucFacility"></strong></div>
          <div class="d-flex justify-content-between py-1"><span class="text-muted">Authorization Code</span><span class="badge bg-success-subtle text-success-emphasis" id="qrSucAuth"></span></div>
        </div>
        <div class="d-grid gap-2">
          <a href="#" id="qrSucPrintLink" target="_blank" class="btn btn-success fw-semibold">
            <span class="material-symbols-outlined align-middle me-1" style="font-size:18px">print</span> Print Referral Slip
          </a>
          <a href="#" id="qrSucPdfLink" target="_blank" class="btn btn-outline-success fw-semibold">
            <span class="material-symbols-outlined align-middle me-1" style="font-size:18px">download</span> Download Referral Slip (PDF)
          </a>
          <button type="button" class="btn btn-outline-secondary" onclick="_startAnotherReferral()">
            <span class="material-symbols-outlined align-middle me-1" style="font-size:17px">add</span> Start Another Referral
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

@php
  $facilitiesJson = $facilities->map(function($f) {
      return [
          'id' => $f->id,
          'name' => $f->name,
          'type' => $f->type ?? '',
          'location' => trim(($f->lga ?? '') . ', ' . ($f->ward ?? ''), ', '),
      ];
  })->values();
  $icdJson = $icdCodes->map(fn($c) => ['id' => (string) $c->id, 'code' => $c->code, 'desc' => $c->description])->values();
@endphp

@endsection

@push('scripts')
<script>
const _qrSearchUrl = '{{ route("doctor.quick-referral.search-beneficiary", [], false) }}';
const _qrStoreUrl  = '{{ route("doctor.quick-referral.store", [], false) }}';
const _qrCsrf      = document.querySelector('#quickReferralForm input[name="_token"]')?.value || document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
const _icdData     = @json($icdJson);
const _facData     = @json($facilitiesJson);

function _escHtml(str) {
    return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function _showQrToast(type, msg) {
    let container = document.getElementById('_qrToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = '_qrToastContainer';
        container.style.cssText = 'position:fixed;top:20px;right:20px;z-index:9999;display:flex;flex-direction:column;gap:8px;min-width:280px;max-width:420px';
        document.body.appendChild(container);
    }
    const colors = { success:'#016634', danger:'#dc3545', warning:'#e67e22', info:'#0dcaf0' };
    const icons  = { success:'check_circle', danger:'error', warning:'warning', info:'info' };
    const toast  = document.createElement('div');
    toast.style.cssText = `background:#fff;border-left:4px solid ${colors[type]||'#016634'};border-radius:8px;padding:12px 16px;box-shadow:0 4px 20px rgba(0,0,0,.15);display:flex;align-items:center;gap:10px`;
    toast.innerHTML = `<span class="material-symbols-outlined" style="color:${colors[type]||'#016634'};font-size:20px">${icons[type]||'info'}</span><span style="font-size:13.5px;flex:1">${_escHtml(msg)}</span><span onclick="this.parentElement.remove()" style="cursor:pointer;color:#999;font-size:18px;line-height:1">&times;</span>`;
    container.appendChild(toast);
    setTimeout(() => { toast.remove(); }, 5000);
}

// ── 1. Beneficiary Live Search ───────────────────────────────────
let _benTimer = null;
let _benResults = [];
const _benInput = document.getElementById('beneficiarySearchInput');
const _benBox   = document.getElementById('beneficiarySearchResults');
const _benSpin  = document.getElementById('beneficiarySearchSpinner');

async function _runBeneficiarySearch() {
    const q = (_benInput?.value || '').trim();
    if (q.length < 2) {
        _benBox.style.display = 'none';
        return;
    }
    const allFac = document.getElementById('searchAllFacilities')?.checked ? '1' : '0';
    _benSpin.style.display = '';
    try {
        const res = await fetch(`${_qrSearchUrl}?q=${encodeURIComponent(q)}&all_facilities=${allFac}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        });
        _benResults = await res.json();
        if (!_benResults.length) {
            _benBox.innerHTML = '<div class="p-3 text-center text-muted small">No matching beneficiaries found.</div>';
        } else {
            _benBox.innerHTML = _benResults.map((p, idx) => `
                <div class="search-result-row" onclick="_selectBeneficiary(${idx})">
                    <div>
                        <div class="fw-semibold" style="color:#1e293b">${_escHtml(p.name)}</div>
                        <div class="small text-muted">
                            ${_escHtml(p.boschma_no || '—')} &bull; ${_escHtml(p.type)}
                            ${p.age !== null ? ' &bull; ' + p.age + ' yrs' : ''}
                            ${p.gender ? ' &bull; ' + _escHtml(p.gender) : ''}
                        </div>
                        <div style="font-size:11px;color:#64748b">${_escHtml(p.facility_name)} &middot; ${_escHtml(p.program_name)}</div>
                    </div>
                    <span class="badge ${p.has_patient ? 'bg-success-subtle text-success-emphasis' : 'bg-warning-subtle text-warning-emphasis'}">
                        ${p.has_patient ? _escHtml(p.file_number) : 'New File'}
                    </span>
                </div>
            `).join('');
        }
        _benBox.style.display = '';
    } catch (e) {
        _benBox.innerHTML = '<div class="p-3 text-center text-danger small">Failed to search beneficiaries.</div>';
        _benBox.style.display = '';
    } finally {
        _benSpin.style.display = 'none';
    }
}

_benInput?.addEventListener('input', function() {
    clearTimeout(_benTimer);
    _benTimer = setTimeout(_runBeneficiarySearch, 300);
});
document.getElementById('searchAllFacilities')?.addEventListener('change', _runBeneficiarySearch);

function _selectBeneficiary(idx) {
    const p = _benResults[idx];
    if (!p) return;
    document.getElementById('enrolleeType').value = p.type;
    document.getElementById('enrolleeId').value = p.id;
    document.getElementById('selPatName').textContent = p.name;
    document.getElementById('selPatMeta').textContent = [
        p.boschma_no || 'No BOSCHMA ID',
        p.type ? p.type.toUpperCase() : '',
        p.gender || '',
        p.age !== null ? (p.age + ' yrs') : '',
        p.program_name || '',
        p.facility_name || '',
        p.file_number ? ('File: ' + p.file_number) : 'New patient file will be created'
    ].filter(Boolean).join(' • ');

    const avatar = document.getElementById('selPatAvatar');
    if (p.photo_url) {
        avatar.innerHTML = `<img src="${_escHtml(p.photo_url)}" style="width:100%;height:100%;object-fit:cover" alt="">`;
    } else {
        avatar.innerHTML = '<span class="material-symbols-outlined">person</span>';
    }

    document.getElementById('patientSearchBlock').style.display = 'none';
    document.getElementById('selectedPatientCard').style.display = '';
    _benBox.style.display = 'none';
}

function _clearSelectedPatient() {
    document.getElementById('enrolleeType').value = '';
    document.getElementById('enrolleeId').value = '';
    document.getElementById('selectedPatientCard').style.display = 'none';
    document.getElementById('patientSearchBlock').style.display = '';
    _benInput.focus();
}

// ── 2. Triage BMI & Priority Auto-Calculation ────────────────────
let _manualPriority = false;

function _setPriority(prio, isManual = false) {
    if (isManual) _manualPriority = true;
    document.getElementById('overallPriority').value = prio;
    document.querySelectorAll('.prio-pill').forEach(btn => {
        btn.classList.remove('active-green', 'active-yellow', 'active-red');
        if (btn.dataset.prio === prio) {
            btn.classList.add('active-' + prio.toLowerCase());
        }
    });
}

function _recalcTriage() {
    const wt = parseFloat(document.getElementById('vtWeight').value);
    const ht = parseFloat(document.getElementById('vtHeight').value);
    const bmiBadge = document.getElementById('bmiLiveBadge');
    if (wt > 0 && ht > 0) {
        const m = ht / 100;
        const bmi = (wt / (m * m)).toFixed(1);
        document.getElementById('bmiLiveValue').textContent = bmi;
        bmiBadge.style.display = '';
    } else {
        bmiBadge.style.display = 'none';
    }

    if (_manualPriority) return;

    const t = parseFloat(document.getElementById('vtTemp').value);
    const sys = parseInt(document.getElementById('vtSys').value, 10);
    const dia = parseInt(document.getElementById('vtDia').value, 10);
    const pulse = parseInt(document.getElementById('vtPulse').value, 10);
    const resp = parseInt(document.getElementById('vtResp').value, 10);
    const spo2 = parseInt(document.getElementById('vtSpo2').value, 10);

    let prio = 'Green';
    if ((!isNaN(t) && (t > 38.5 || t < 35.0)) ||
        (!isNaN(sys) && (sys > 180 || sys < 90)) ||
        (!isNaN(dia) && (dia > 110 || dia < 60)) ||
        (!isNaN(pulse) && (pulse > 120 || pulse < 50)) ||
        (!isNaN(resp) && (resp > 24 || resp < 12)) ||
        (!isNaN(spo2) && spo2 < 90)) {
        prio = 'Red';
    } else if ((!isNaN(t) && (t > 37.5 || t < 36.0)) ||
        (!isNaN(sys) && (sys > 160 || sys < 100)) ||
        (!isNaN(dia) && (dia > 100 || dia < 65)) ||
        (!isNaN(pulse) && (pulse > 100 || pulse < 60)) ||
        (!isNaN(resp) && (resp > 20 || resp < 14)) ||
        (!isNaN(spo2) && spo2 < 95)) {
        prio = 'Yellow';
    }
    _setPriority(prio, false);
}

document.querySelectorAll('.vital-input').forEach(el => {
    el.addEventListener('input', _recalcTriage);
});

// ── 4 & 6. Provisional & Confirmed ICD Diagnoses ─────────────────
const _provSelected = new Set();
const _confSelected = new Set();

function _renderIcdList(containerId, selectedSet, fnName, query) {
    const c = document.getElementById(containerId);
    if (!c) return;
    const q = (query || '').toLowerCase().trim();
    const filtered = q ? _icdData.filter(x => (x.code + ' ' + x.desc).toLowerCase().includes(q)) : _icdData;
    const shown = filtered.slice(0, 60);
    if (!shown.length) {
        c.innerHTML = '<p class="text-center text-muted small py-3">No matching ICD codes found</p>';
        return;
    }
    c.innerHTML = shown.map(item => {
        const sel = selectedSet.has(item.id);
        return `<label class="d-flex align-items-start gap-2 px-2 py-2 rounded-2 mb-1"
            style="cursor:pointer;border:1px solid ${sel?'#016634':'#eee'};background:${sel?'#f0f9f6':'#fff'}">
            <input type="checkbox" value="${_escHtml(item.id)}" ${sel?'checked':''} onchange="${fnName}(this)"
                style="width:17px;height:17px;flex-shrink:0;margin-top:2px;accent-color:#016634">
            <span>
                <span class="badge me-1" style="background:#e8f0ee;color:#016634;font-size:11px">${_escHtml(item.code)}</span>
                <span style="font-size:13px">${_escHtml(item.desc)}</span>
            </span>
        </label>`;
    }).join('') + (filtered.length > 60 ? `<p class="text-center text-muted small py-2">Showing 60 of ${filtered.length} — type to filter</p>` : '');
}

function _syncDxUI(prefix, setObj, fieldName) {
    const chips = document.getElementById(prefix + 'Chips');
    const inputs = document.getElementById(prefix + 'DxInputs');
    const numEl = document.getElementById(prefix + 'DxNum');
    const msgEl = document.getElementById('no' + (prefix === 'prov' ? 'Prov' : 'Conf') + 'DxMsg');

    chips.innerHTML = '';
    inputs.innerHTML = '';
    setObj.forEach(id => {
        const code = _icdData.find(x => x.id === id);
        if (code) {
            const chip = document.createElement('span');
            chip.className = 'icd-chip';
            chip.innerHTML = `${_escHtml(code.code)} – ${_escHtml(code.desc.substring(0, 42))}${code.desc.length > 42 ? '…' : ''} <span class="remove" onclick="_removeDx('${prefix}','${id}')">✕</span>`;
            chips.appendChild(chip);
        }
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = fieldName;
        inp.value = id;
        inputs.appendChild(inp);
    });
    numEl.textContent = setObj.size;
    msgEl.style.display = setObj.size > 0 ? 'none' : '';
}

function _onProvDxChange(cb) {
    if (cb.checked) _provSelected.add(cb.value); else _provSelected.delete(cb.value);
    _syncDxUI('prov', _provSelected, 'provisional_diagnosis[]');
    _renderIcdList('provDxList', _provSelected, '_onProvDxChange', document.getElementById('provDxSearch').value);
}

function _onConfDxChange(cb) {
    if (cb.checked) _confSelected.add(cb.value); else _confSelected.delete(cb.value);
    _syncDxUI('conf', _confSelected, 'confirmed_diagnosis[]');
    _renderIcdList('confDxList', _confSelected, '_onConfDxChange', document.getElementById('confDxSearch').value);
}

function _removeDx(prefix, id) {
    if (prefix === 'prov') {
        _provSelected.delete(id);
        _syncDxUI('prov', _provSelected, 'provisional_diagnosis[]');
        _renderIcdList('provDxList', _provSelected, '_onProvDxChange', document.getElementById('provDxSearch').value);
    } else {
        _confSelected.delete(id);
        _syncDxUI('conf', _confSelected, 'confirmed_diagnosis[]');
        _renderIcdList('confDxList', _confSelected, '_onConfDxChange', document.getElementById('confDxSearch').value);
    }
}

function _copyProvToConf() {
    if (!_provSelected.size) {
        _showQrToast('info', 'No provisional diagnoses to copy.');
        return;
    }
    _provSelected.forEach(id => _confSelected.add(id));
    _syncDxUI('conf', _confSelected, 'confirmed_diagnosis[]');
    _renderIcdList('confDxList', _confSelected, '_onConfDxChange', document.getElementById('confDxSearch').value);
    _showQrToast('success', 'Copied provisional diagnoses to confirmed.');
}

document.getElementById('provDxSearch')?.addEventListener('input', function() {
    _renderIcdList('provDxList', _provSelected, '_onProvDxChange', this.value);
});
document.getElementById('confDxSearch')?.addEventListener('input', function() {
    _renderIcdList('confDxList', _confSelected, '_onConfDxChange', this.value);
});

// ── 5. Investigations ────────────────────────────────────────────
const _invSelected = new Map(); // uuid => {name, cat}

document.getElementById('invReqSelect')?.addEventListener('change', function() {
    document.getElementById('invSearchArea').style.display = this.value === 'Yes' ? '' : 'none';
});

document.getElementById('invSearch')?.addEventListener('input', function() {
    const q = this.value.toLowerCase().trim();
    document.querySelectorAll('#invServiceList .inv-item').forEach(el => {
        el.style.display = (!q || el.dataset.s.includes(q)) ? 'flex' : 'none';
    });
});

function _toggleInv(el) {
    const id = el.dataset.itemId;
    const val = el.dataset.val;
    const cat = el.dataset.cat;
    if (_invSelected.has(id)) {
        _invSelected.delete(id);
        el.classList.remove('selected');
        el.querySelector('.inv-check').textContent = '';
    } else {
        _invSelected.set(id, { name: val, cat });
        el.classList.add('selected');
        el.querySelector('.inv-check').textContent = '✓';
    }
    _syncInvUI();
}

function _removeInvChip(id) {
    _invSelected.delete(id);
    const el = document.querySelector(`#invServiceList .inv-item[data-item-id="${id}"]`);
    if (el) {
        el.classList.remove('selected');
        el.querySelector('.inv-check').textContent = '';
    }
    _syncInvUI();
}

function _syncInvUI() {
    const chips = document.getElementById('invChips');
    const inputs = document.getElementById('invInputs');
    chips.innerHTML = '';
    inputs.innerHTML = '';
    _invSelected.forEach((info, id) => {
        const bg = info.cat === 'rad' ? '#fef3e8' : (info.cat === 'other' ? '#f0f0fe' : '#e6f5ed');
        const fg = info.cat === 'rad' ? '#d68910' : (info.cat === 'other' ? '#5c6bc0' : '#016634');
        const chip = document.createElement('span');
        chip.className = 'icd-chip';
        chip.style.background = bg;
        chip.style.color = fg;
        chip.innerHTML = `${_escHtml(info.name)} <small style="opacity:.7">(${_escHtml(info.cat)})</small> <span class="remove" onclick="_removeInvChip('${id}')">✕</span>`;
        chips.appendChild(chip);

        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'services[]';
        inp.value = `${info.name}::${id}`;
        inputs.appendChild(inp);
    });
}

// ── 7. Receiving Facility Search ─────────────────────────────────
const _facInput = document.getElementById('facilitySearch');
const _facBox   = document.getElementById('facilityList');

_facInput?.addEventListener('input', function() {
    const q = this.value.toLowerCase().trim();
    if (q.length < 2) { _facBox.style.display = 'none'; return; }
    const matches = _facData.filter(f =>
        f.name.toLowerCase().includes(q) || (f.location && f.location.toLowerCase().includes(q)) || (f.type && f.type.toLowerCase().includes(q))
    ).slice(0, 30);

    if (!matches.length) {
        _facBox.innerHTML = '<div class="p-3 text-muted text-center small">No facilities found</div>';
    } else {
        _facBox.innerHTML = matches.map(f => `
            <div class="search-result-row" onclick="_pickFacility(${f.id})">
                <div>
                    <div class="fw-medium" style="font-size:14px">${_escHtml(f.name)}</div>
                    <div class="text-muted" style="font-size:11px">${[_escHtml(f.type), _escHtml(f.location)].filter(Boolean).join(' · ')}</div>
                </div>
                <span class="material-symbols-outlined" style="font-size:16px;color:#016634">arrow_forward</span>
            </div>
        `).join('');
    }
    _facBox.style.display = '';
});

document.addEventListener('click', function(e) {
    if (_facInput && !_facInput.contains(e.target) && !_facBox.contains(e.target)) {
        _facBox.style.display = 'none';
    }
});

function _pickFacility(id) {
    const f = _facData.find(x => String(x.id) === String(id));
    if (!f) return;
    document.getElementById('selectedFacilityId').value = f.id;
    _facInput.value = '';
    _facBox.style.display = 'none';
    const badge = document.getElementById('facilitySelected');
    badge.innerHTML = `<div class="d-flex align-items-center gap-2 px-3 py-2 rounded-3" style="background:#e6f5ed;border:1px solid #c3e6d8">
        <span class="material-symbols-outlined" style="font-size:18px;color:#016634">local_hospital</span>
        <div class="flex-grow-1">
            <div class="fw-semibold" style="font-size:14px;color:#016634">${_escHtml(f.name)}</div>
            <div class="text-muted" style="font-size:11px">${[_escHtml(f.type), _escHtml(f.location)].filter(Boolean).join(' · ')}</div>
        </div>
        <span class="material-symbols-outlined" style="cursor:pointer;color:#64748b;font-size:18px" onclick="_clearFacility()">close</span>
    </div>`;
    badge.style.display = '';
}

function _clearFacility() {
    document.getElementById('selectedFacilityId').value = '';
    document.getElementById('facilitySelected').style.display = 'none';
}

// ── Submit & Reset ───────────────────────────────────────────────
async function _submitQuickReferral() {
    if (!document.getElementById('enrolleeId').value) {
        _showQrToast('warning', 'Please search and select a patient first.');
        document.getElementById('sec-register').scrollIntoView({ behavior: 'smooth' });
        return;
    }
    if (!document.getElementById('pastMedicalHistory').value.trim()) {
        _showQrToast('warning', 'Please enter Past Medical History.');
        document.getElementById('pastMedicalHistory').scrollIntoView({ behavior: 'smooth', block: 'center' });
        document.getElementById('pastMedicalHistory').focus();
        return;
    }
    if (!document.getElementById('presentingComplaints').value.trim()) {
        _showQrToast('warning', 'Please enter History Taking / Presenting Complaints.');
        document.getElementById('presentingComplaints').scrollIntoView({ behavior: 'smooth', block: 'center' });
        document.getElementById('presentingComplaints').focus();
        return;
    }
    if (!document.getElementById('physicalExamination').value.trim()) {
        _showQrToast('warning', 'Please enter Physical Examination findings.');
        document.getElementById('physicalExamination').scrollIntoView({ behavior: 'smooth', block: 'center' });
        document.getElementById('physicalExamination').focus();
        return;
    }
    if (_provSelected.size === 0) {
        _showQrToast('warning', 'Please select at least one Provisional Diagnosis.');
        document.getElementById('provDxSearch').scrollIntoView({ behavior: 'smooth', block: 'center' });
        document.getElementById('provDxSearch').focus();
        return;
    }
    if (_confSelected.size === 0) {
        _showQrToast('warning', 'Please select at least one Confirmed Diagnosis.');
        document.getElementById('confDxSearch').scrollIntoView({ behavior: 'smooth', block: 'center' });
        document.getElementById('confDxSearch').focus();
        return;
    }
    if (!document.getElementById('selectedFacilityId').value) {
        _showQrToast('warning', 'Please select a receiving facility.');
        _facInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
        _facInput.focus();
        return;
    }
    if (!document.getElementById('referralReason').value.trim()) {
        _showQrToast('warning', 'Please provide a reason for referral.');
        document.getElementById('referralReason').scrollIntoView({ behavior: 'smooth', block: 'center' });
        document.getElementById('referralReason').focus();
        return;
    }

    const btn = document.getElementById('submitQuickReferralBtn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Submitting Referral...';

    try {
        const csrfToken = document.querySelector('#quickReferralForm input[name="_token"]')?.value || _qrCsrf;
        const formData = new FormData(document.getElementById('quickReferralForm'));
        const res = await fetch(_qrStoreUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: formData
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            if (res.status === 419) {
                throw new Error('Your session expired. Please refresh the page and try again.');
            }
            const errMsg = data.errors ? Object.values(data.errors).flat().join(', ') : (data.error || data.message || `Submission failed (HTTP ${res.status}).`);
            throw new Error(errMsg);
        }

        document.getElementById('qrSuccessMessage').textContent = data.message || 'Referral completed successfully.';
        document.getElementById('qrSucPatient').textContent = data.patient_name || '—';
        document.getElementById('qrSucIds').textContent = [data.boschma_no, data.file_number].filter(Boolean).join(' / ');
        document.getElementById('qrSucFacility').textContent = data.to_facility_name || '—';
        document.getElementById('qrSucAuth').textContent = data.auth_code || '—';
        document.getElementById('qrSucPrintLink').href = data.print_url || '#';
        document.getElementById('qrSucPdfLink').href = data.pdf_url || '#';

        bootstrap.Modal.getOrCreateInstance(document.getElementById('quickReferralSuccessModal')).show();
    } catch (e) {
        _showQrToast('danger', e.message || 'Failed to complete referral.');
    } finally {
        btn.disabled = false;
        btn.innerHTML = origHtml;
    }
}

function _resetQuickReferral() {
    document.getElementById('quickReferralForm').reset();
    _clearSelectedPatient();
    _clearFacility();
    _manualPriority = false;
    _setPriority('Green', false);
    document.getElementById('bmiLiveBadge').style.display = 'none';
    _provSelected.clear();
    _confSelected.clear();
    _syncDxUI('prov', _provSelected, 'provisional_diagnosis[]');
    _syncDxUI('conf', _confSelected, 'confirmed_diagnosis[]');
    _renderIcdList('provDxList', _provSelected, '_onProvDxChange', '');
    _renderIcdList('confDxList', _confSelected, '_onConfDxChange', '');
    _invSelected.clear();
    document.querySelectorAll('#invServiceList .inv-item').forEach(el => {
        el.classList.remove('selected');
        el.querySelector('.inv-check').textContent = '';
    });
    _syncInvUI();
    document.getElementById('invSearchArea').style.display = 'none';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function _startAnotherReferral() {
    const modal = bootstrap.Modal.getInstance(document.getElementById('quickReferralSuccessModal'));
    if (modal) modal.hide();
    _resetQuickReferral();
}

document.addEventListener('DOMContentLoaded', function() {
    _renderIcdList('provDxList', _provSelected, '_onProvDxChange', '');
    _renderIcdList('confDxList', _confSelected, '_onConfDxChange', '');
});
</script>
@endpush

