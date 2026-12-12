
    @if($vitalSign)
    <div class="consult-card">
        <div class="consult-card-header d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <span class="material-symbols-outlined" style="font-size:20px">monitor_heart</span>
                Vital Signs (Triage)
            </div>
            @if($vitalSign->overall_priority)
                @php
                    $pBadge = match($vitalSign->overall_priority) {
                        'Red' => 'bg-danger text-white',
                        'Yellow' => 'bg-warning text-dark',
                        default => 'bg-success text-white'
                    };
                @endphp
                <span class="badge {{ $pBadge }}">{{ $vitalSign->overall_priority }} Priority</span>
            @endif
        </div>
        <div class="p-3">
            <div class="row g-2 text-center">
                @foreach([
                    ['Temp','temperature','°C'],
                    ['BP','blood_pressure_systolic','/'.($vitalSign->blood_pressure_diastolic??'?').' mmHg'],
                    ['Pulse','pulse_rate','bpm'],
                    ['SpO2','spo2','%'],
                    ['RR','respiration_rate','/min'],
                    ['Weight','weight','kg'],
                    ['Height','height','cm'],
                    ['BMI','bmi','kg/m²']
                ] as [$lbl,$fld,$unit])
                <div class="col-6 col-md-3">
                    <div class="bg-light rounded-3 p-2">
                        <div class="text-muted" style="font-size:11px">{{ $lbl }}</div>
                        <div class="fw-bold" style="color:#016634">{{ $vitalSign->$fld ?? '-' }}</div>
                        <div style="font-size:10px;color:#999">{{ $unit }}</div>
                    </div>
                </div>
                @endforeach
            </div>

            @if(!empty($vitalSign->notes))
            <div class="mt-3 p-3 rounded-3" style="background:#f8fafc; border-left:4px solid #016634;">
                <div class="d-flex align-items-center gap-1 mb-1">
                    <span class="material-symbols-outlined" style="font-size:18px; color:#016634">clinical_notes</span>
                    <strong style="font-size:13px; color:#016634;">Clinical Notes from Triage:</strong>
                    @if($vitalSign->takenBy)
                        <small class="text-muted ms-1">(Recorded by: {{ $vitalSign->takenBy->name }})</small>
                    @endif
                </div>
                <div class="text-dark ps-4" style="font-size:13.5px; white-space:pre-wrap; line-height:1.5;">{{ $vitalSign->notes }}</div>
            </div>
            @endif
        </div>
    </div>
    @endif
<div class="step-pane" id="step1">
    <div class="d-flex justify-content-between align-items-start align-items-sm-center flex-wrap gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1" style="color:#016634">Clinical Assessment</h4>
            <p class="text-muted small mb-0">Record patient history, examination findings, and provisional diagnosis</p>
        </div>
        <button type="button" id="viewPmhBtn" class="btn btn-sm d-inline-flex align-items-center gap-2"
            onclick="togglePastMedicalHistory()"
            style="background:#f8fafc;color:#334155;border:1px solid #cbd5e1;border-radius:8px;padding:7px 13px;font-size:13px;font-weight:600">
            <span class="material-symbols-outlined" style="font-size:17px;color:#475569">history</span>
            <span id="viewPmhBtnText">View Past Medical History</span>
            <span class="material-symbols-outlined" id="viewPmhChevron" style="font-size:17px;color:#64748b;transition:transform .2s ease">expand_more</span>
        </button>
    </div>

    <!-- Collapsible Lazy-Loaded Past Medical History Drawer (Distinct Slate Timeline Sheet) -->
    <div id="pastMedicalHistoryPanel" class="pmh-sheet"
         style="display:none;background:#f1f5f9;border:1px solid #cbd5e1;border-left:4px solid #334155;border-radius:10px;padding:14px 16px;margin-bottom:18px">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-2 mb-2" style="border-bottom:1px solid #dce3ec">
            <div class="d-flex align-items-center gap-2">
                <span class="material-symbols-outlined" style="font-size:17px;color:#334155">history</span>
                <span style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#334155">Past Medical History</span>
                <span id="pmhCountBadge" style="display:none;font-size:11px;font-weight:600;color:#64748b"></span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" id="refreshPmhBtn"
                    onclick="loadPastMedicalHistory(true)"
                    style="background:transparent;border:none;padding:2px 6px;font-size:12px;font-weight:600;color:#475569;display:inline-flex;align-items:center;gap:3px;cursor:pointer">
                    <span class="material-symbols-outlined" style="font-size:15px">refresh</span> Refresh
                </button>
                <button type="button"
                    onclick="togglePastMedicalHistory()"
                    style="background:transparent;border:none;padding:2px 6px;font-size:12px;font-weight:600;color:#64748b;display:inline-flex;align-items:center;gap:2px;cursor:pointer">
                    <span class="material-symbols-outlined" style="font-size:15px">close</span> Close
                </button>
            </div>
        </div>
        <div id="pastMedicalHistoryContent" style="max-height:480px;overflow-y:auto;padding-right:4px"></div>
    </div>

    <!-- Past Medical History -->
    <div class="consult-card">
        <div class="consult-card-header">
            <span class="material-symbols-outlined" style="font-size:20px">medical_information</span>
            Past Medical History
            <span class="badge ms-auto" style="background:#fee2e2;color:#dc2626">Required</span>
        </div>
        <div class="p-3">
            <textarea name="past_medical_history" id="past_medical_history" class="form-control border-0 bg-light rounded-3" rows="3"
                placeholder="Document chronic illnesses (e.g., hypertension, diabetes, asthma), previous hospitalizations, surgeries, drug allergies..."
                style="resize:vertical" required>{{ old('past_medical_history', $savedData['past_medical_history'] ?? '') }}</textarea>
        </div>
    </div>

    <!-- History -->
    <div class="consult-card">
        <div class="consult-card-header">
            <span class="material-symbols-outlined" style="font-size:20px">history_edu</span>
            History Taking / Presenting Complaints
            <span class="badge ms-auto" style="background:#fee2e2;color:#dc2626">Required</span>
        </div>
        <div class="p-3">
            <textarea name="presenting_complaints" id="presenting_complaints" class="form-control border-0 bg-light rounded-3" rows="4"
                placeholder="Describe the patient's presenting complaints, onset, duration, severity..."
                style="resize:none" required>{{ old('presenting_complaints', $savedData['presenting_complaints'] ?? '') }}</textarea>
        </div>
    </div>

    <!-- Physical Examination -->
    <div class="consult-card">
        <div class="consult-card-header">
            <span class="material-symbols-outlined" style="font-size:20px">stethoscope</span>
            Physical Examination
            <span class="badge ms-auto" style="background:#fee2e2;color:#dc2626">Required</span>
        </div>
        <div class="p-3">
            <textarea name="physical_examination" id="physical_examination" class="form-control border-0 bg-light rounded-3" rows="5"
                placeholder="Document all examination findings here..." required>{{ old('physical_examination', $savedData['physical_examination'] ?? '') }}</textarea>
        </div>
    </div>

    <!-- Provisional Diagnosis -->
    <div class="consult-card">
        <div class="consult-card-header">
            <span class="material-symbols-outlined" style="font-size:20px">diagnosis</span>
            Provisional Diagnosis (<span id="provDxNum">0</span>)
            <span class="badge ms-auto" style="background:#fee2e2;color:#dc2626">Required</span>
        </div>
        <div class="p-3">
            <!-- Selected chips (visual) -->
            <div id="provChips" class="mb-2"></div>
            <p class="text-muted small mb-3" id="noProvDxMsg">No provisional diagnosis selected yet.</p>
            <!-- Hidden inputs for form submission -->
            <div id="provDxInputs"></div>

            <!-- Search -->
            <div class="input-group mb-3">
                <span class="input-group-text border-0 bg-light"><span class="material-symbols-outlined" style="font-size:18px;color:#016634">search</span></span>
                <input type="text" id="provDxSearch" class="form-control border-0 bg-light" placeholder="Search ICD codes or descriptions...">
            </div>
            <div style="max-height:360px;overflow-y:auto" id="provDxList">
                <p class="text-center text-muted small py-4">Loading codes…</p>
            </div>
        </div>
    </div>

    <div class="consult-footer">
        <a href="{{ route('doctor.queue') }}" class="btn-step-prev btn">Back to Queue</a>
        <button type="button" class="btn-step-next btn" onclick="saveAndContinueStep1(this)">
            <span class="material-symbols-outlined align-middle me-1" style="font-size:16px">save</span> Save and Continue
        </button>
    </div>
</div>

<script>
const _step1SaveUrl = '{{ route("doctor.consultation.update-clinical-assessment", $encounter) }}';
const _pmhFetchUrl  = '{{ route("doctor.consultation.past-history", $encounter) }}';
const _step1Csrf   = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';

let _pmhLoaded = false;
let _pmhLoading = false;
let _pmhOpen = false;

function togglePastMedicalHistory() {
    const panel = document.getElementById('pastMedicalHistoryPanel');
    const chevron = document.getElementById('viewPmhChevron');
    const btnText = document.getElementById('viewPmhBtnText');
    if (!panel) return;

    _pmhOpen = !_pmhOpen;
    panel.style.display = _pmhOpen ? 'block' : 'none';
    if (chevron) chevron.style.transform = _pmhOpen ? 'rotate(180deg)' : 'rotate(0deg)';
    if (btnText) btnText.textContent = _pmhOpen ? 'Hide Past Medical History' : 'View Past Medical History';

    if (_pmhOpen && !_pmhLoaded && !_pmhLoading) {
        loadPastMedicalHistory(false);
    }
}

async function loadPastMedicalHistory(forceRefresh = false) {
    const content = document.getElementById('pastMedicalHistoryContent');
    const badge = document.getElementById('pmhCountBadge');
    const refreshBtn = document.getElementById('refreshPmhBtn');
    if (!content || _pmhLoading) return;
    if (_pmhLoaded && !forceRefresh) return;

    _pmhLoading = true;
    if (refreshBtn) refreshBtn.disabled = true;
    content.innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-secondary mb-2" role="status" style="width:1.75rem;height:1.75rem">
                <span class="visually-hidden">Loading...</span>
            </div>
            <div class="text-muted small fw-medium">Loading past medical history...</div>
        </div>
    `;

    try {
        const res = await fetch(_pmhFetchUrl, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        });
        if (!res.ok) throw new Error('Server error (' + res.status + ')');
        const data = await res.json();
        content.innerHTML = data.html || '<p class="text-muted text-center mb-0 py-3">No past medical history found.</p>';
        if (badge) {
            const c = data.count ?? 0;
            badge.textContent = `(${c} ${c === 1 ? 'visit' : 'visits'})`;
            badge.style.display = 'inline';
        }
        _pmhLoaded = true;
    } catch (e) {
        _pmhLoaded = false;
        content.innerHTML = `
            <div class="alert alert-danger d-flex align-items-center justify-content-between gap-2 mb-0">
                <span><span class="material-symbols-outlined align-middle me-1" style="font-size:18px">error</span> Failed to load past medical history.</span>
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="loadPastMedicalHistory(true)">Retry</button>
            </div>
        `;
    } finally {
        _pmhLoading = false;
        if (refreshBtn) refreshBtn.disabled = false;
    }
}

document.getElementById('pastMedicalHistoryContent')?.addEventListener('click', function(e) {
    const header = e.target.closest('[data-pmh-toggle]');
    if (!header || e.target.closest('a, button')) return;
    const targetId = header.getAttribute('data-pmh-toggle');
    const body = document.getElementById(targetId);
    if (!body) return;
    const isHidden = body.style.display === 'none';
    body.style.display = isHidden ? 'block' : 'none';
    const chev = header.querySelector('.pmh-enc-chevron');
    if (chev) chev.style.transform = isHidden ? 'rotate(180deg)' : 'rotate(0deg)';
});

function _extractApiError(data, fallback) {
    if (data?.errors && typeof data.errors === 'object') {
        const firstList = Object.values(data.errors).find(v => Array.isArray(v) && v.length);
        if (firstList) return firstList[0];
    }
    return data?.error || data?.message || fallback;
}

function validateStep1Fields() {
    const pmhEl = document.getElementById('past_medical_history');
    const complaintsEl = document.getElementById('presenting_complaints');
    const examEl = document.getElementById('physical_examination');
    const provSearchEl = document.getElementById('provDxSearch');

    if (!pmhEl?.value?.trim()) {
        _showToast('warning', 'Please enter past medical history.');
        pmhEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        pmhEl?.focus();
        return false;
    }
    if (!complaintsEl?.value?.trim()) {
        _showToast('warning', 'Please enter history taking / presenting complaints.');
        complaintsEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        complaintsEl?.focus();
        return false;
    }
    if (!examEl?.value?.trim()) {
        _showToast('warning', 'Please enter physical examination findings.');
        examEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        examEl?.focus();
        return false;
    }
    if (typeof _provSelected === 'undefined' || _provSelected.size === 0) {
        _showToast('warning', 'Please select at least one provisional diagnosis.');
        provSearchEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        provSearchEl?.focus();
        return false;
    }
    return true;
}

function _buildStep1FormData() {
    const body = new FormData();
    body.append('past_medical_history', document.getElementById('past_medical_history')?.value?.trim() || '');
    body.append('presenting_complaints', document.getElementById('presenting_complaints')?.value?.trim() || '');
    body.append('physical_examination', document.getElementById('physical_examination')?.value?.trim() || '');
    _provSelected.forEach(id => body.append('provisional_diagnosis[]', id));
    return body;
}

async function updateClinicalAssessment() {
    if (!validateStep1Fields()) return;

    const btn = document.getElementById('step1SaveBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
    }

    try {
        const res = await fetch(_step1SaveUrl, {
            method: 'POST',
            body: _buildStep1FormData(),
            headers: {
                'X-CSRF-TOKEN': _step1Csrf,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.error) {
            throw new Error(_extractApiError(data, 'Failed to save assessment.'));
        }
        _showToast('success', data.message || 'Clinical assessment updated.');
    } catch (e) {
        _showToast('danger', e.message || 'Failed to save assessment.');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined align-middle me-1" style="font-size:16px">save</span> Save';
        }
    }
}

async function saveAndContinueStep1(triggerBtn) {
    if (!validateStep1Fields()) return;

    const btn = triggerBtn || document.querySelector('button[onclick^="saveAndContinueStep1"]');
    const originalContent = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
    }

    try {
        const res = await fetch(_step1SaveUrl, {
            method: 'POST',
            body: _buildStep1FormData(),
            headers: {
                'X-CSRF-TOKEN': _step1Csrf,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.error) {
            throw new Error(_extractApiError(data, 'Failed to save assessment.'));
        }
        _showToast('success', data.message || 'Clinical assessment saved successfully.');
        setTimeout(() => nextStep(), 500);
    } catch (e) {
        _showToast('danger', e.message || 'Failed to save assessment.');
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalContent;
        }
    }
}

// Reset button state when step becomes visible
function resetStep1ButtonState() {
    const saveBtn = document.querySelector('button[onclick^="saveAndContinueStep1"]');
    if (saveBtn) {
        saveBtn.disabled = false;
        saveBtn.innerHTML = '<span class="material-symbols-outlined align-middle me-1" style="font-size:16px">save</span> Save and Continue';
    }
}

// Add event listener for step visibility
document.addEventListener('DOMContentLoaded', function() {
    // Reset button state when step 1 becomes active
    const observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            if (mutation.type === 'attributes' && mutation.attributeName === 'class') {
                const step1 = document.getElementById('step1');
                if (step1 && step1.classList.contains('active')) {
                    resetStep1ButtonState();
                }
            }
        });
    });
    
    // Observe step 1 for class changes
    const step1 = document.getElementById('step1');
    if (step1) {
        observer.observe(step1, { attributes: true });
    }
    
    // Initial reset in case step is already visible
    if (step1 && step1.classList.contains('active')) {
        resetStep1ButtonState();
    }
});
</script>

<script>
// Pre-populate from saved/old data
const _provSelected = new Set(@json(array_values(array_map('strval', old('provisional_diagnosis', $savedData['provisional_diagnosis'] ?? [])))));

function _provRender(query) {
    _renderIcdList('provDxList', _provSelected, 'onProvDxChange', query);
}

function _provRebuildInputs() {
    const c = document.getElementById('provDxInputs');
    if (!c) return;
    c.innerHTML = '';
    _provSelected.forEach(id => {
        const inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = 'provisional_diagnosis[]'; inp.value = id;
        c.appendChild(inp);
    });
}

function _provRebuildChips() {
    const c = document.getElementById('provChips');
    if (!c) return;
    c.innerHTML = '';
    _provSelected.forEach(id => {
        const code = _icdData.find(x => x.id === id);
        if (!code) return;
        const chip = document.createElement('span');
        chip.className = 'icd-chip'; chip.dataset.id = id;
        chip.innerHTML = `${_escHtml(code.code)} – ${_escHtml(code.desc.substring(0,45))}${code.desc.length>45?'…':''} <span class="remove" onclick="uncheckProvIcd('${id}')">✕</span>`;
        c.appendChild(chip);
    });
}

function onProvDxChange(cb) {
    const id = cb.value;
    if (cb.checked) { _provSelected.add(id); } else { _provSelected.delete(id); }
    // Update row highlight in the rendered list
    cb.closest('.conf-dx-item').style.border     = cb.checked ? '1px solid #016634' : '1px solid #eee';
    cb.closest('.conf-dx-item').style.background = cb.checked ? '#f0f9f6' : '#fff';
    _provRebuildChips();
    _provRebuildInputs();
    updateProvDxCount();
}

function uncheckProvIcd(id) {
    _provSelected.delete(id);
    _provRebuildChips();
    _provRebuildInputs();
    updateProvDxCount();
    // Re-render list so the unchecked item reflects new state
    _provRender(document.getElementById('provDxSearch')?.value || '');
}

function updateProvDxCount() {
    const n = _provSelected.size;
    const el = document.getElementById('provDxNum');
    if (el) el.textContent = n;
    const msg = document.getElementById('noProvDxMsg');
    if (msg) msg.style.display = n > 0 ? 'none' : '';
}

document.getElementById('provDxSearch')?.addEventListener('input', function() {
    _provRender(this.value);
});

document.addEventListener('DOMContentLoaded', function() {
    _provRender('');
    _provRebuildChips();
    _provRebuildInputs();
    updateProvDxCount();
});
</script>

