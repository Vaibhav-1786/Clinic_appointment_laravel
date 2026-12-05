{{-- Voice dictation panel (progressive enhancement; manual typing always works). Included INSIDE the consultation-note draft form. --}}
<input type="hidden" name="dictated" value="0" data-dictation-flag>
<section class="border rounded p-3 mb-3 d-print-none" data-dictation data-locale="{{ app()->getLocale() }}" aria-labelledby="dict-h">
    <h3 class="h6 mb-2" id="dict-h"><i class="bi bi-mic me-1" aria-hidden="true"></i>Voice dictation <span class="badge text-bg-light border">Optional</span></h3>
    <div class="alert alert-warning small py-2" role="note" data-testid="dictation-disclosure">
        <strong>How your voice is handled.</strong> Dictation uses your <em>browser's</em> built-in speech recognition. In Chrome, Edge and Safari the audio is sent by the browser to its vendor's speech service (Google, Microsoft or Apple) to be converted to text, under that vendor's terms; this depends on your browser and device.
        ClinicConnect does not receive, record or store any audio. Only the text you review and save reaches ClinicConnect. Avoid dictating details you do not want sent to your browser vendor, or type the note instead.
    </div>
    <p class="small text-body-secondary mb-2" hidden data-dictation-unsupported role="status">Voice dictation is not supported in this browser. Type the note in the fields below.</p>
    <div data-dictation-controls>
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="dict-ack" data-dictation-ack><label class="form-check-label small" for="dict-ack">I understand how my voice is processed and want to use dictation.</label></div>
        <div class="row g-2 align-items-end mb-2">
            <div class="col-12 col-md-4"><label class="form-label small mb-1" for="dict-target">Dictate into</label>
                <select class="form-select form-select-sm" id="dict-target" data-dictation-target>@foreach (['chief_complaint' => 'Chief complaint', 'examination' => 'Examination', 'assessment' => 'Assessment', 'plan' => 'Plan', 'follow_up' => 'Follow-up'] as $k => $label)<option value="n_{{ $k }}">{{ $label }}</option>@endforeach</select></div>
            <div class="col-12 col-md-8 d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" data-dictation-start disabled><i class="bi bi-mic-fill me-1" aria-hidden="true"></i>Start</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-dictation-pause disabled>Pause</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-dictation-resume disabled>Resume</button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-dictation-stop disabled>Stop</button>
            </div>
        </div>
    </div>
    <p class="small mb-1" role="status" aria-live="polite" data-dictation-status>Ready. You can always type instead.</p>
    <p class="small fst-italic text-body-secondary mb-1" aria-hidden="true" data-dictation-preview></p>
    <p class="small text-body-secondary mb-0">Dictated text is added to the field as editable text. Check it for recognition errors, especially drug names and doses. It is saved only when you press <em>Save draft</em>, and the note is never signed automatically.</p>
</section>
