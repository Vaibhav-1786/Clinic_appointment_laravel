{{-- One cancel dialog and one reschedule dialog shared by the whole page; JS fills in the target URL. --}}
<div class="modal fade" id="cancelModal" tabindex="-1" aria-labelledby="cancelModalLabel" aria-hidden="true">
    <div class="modal-dialog"><form class="modal-content" method="POST" action="#" data-cancel-form data-loading>
        @csrf
        <div class="modal-header"><h2 class="modal-title fs-5" id="cancelModalLabel">Cancel this {{ $noun ?? 'appointment' }}?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <p class="mb-3" data-cancel-summary></p>
            <label for="cancel_reason" class="form-label">Reason (optional)</label>
            <input type="text" id="cancel_reason" name="reason" maxlength="255" class="form-control">
            <div class="form-text">The slot is released immediately and may be given to someone else.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep it</button><button type="submit" class="btn btn-danger">Yes, cancel</button></div>
    </form></div>
</div>
<div class="modal fade" id="rescheduleModal" tabindex="-1" aria-labelledby="rescheduleModalLabel" aria-hidden="true">
    <div class="modal-dialog"><form class="modal-content" method="POST" action="#" data-reschedule-form data-loading>
        @csrf
        <div class="modal-header"><h2 class="modal-title fs-5" id="rescheduleModalLabel">Reschedule</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <p class="mb-3" data-reschedule-summary></p>
            @include('appointments._slot-picker', ['dateName' => 'new_date', 'timeName' => 'new_time', 'dateLabel' => 'New date', 'idPrefix' => 'rs'])
            <label for="rs_note" class="form-label">Note (optional)</label>
            <input type="text" id="rs_note" name="note" maxlength="255" class="form-control">
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary" data-reschedule-submit disabled>Confirm new time</button></div>
    </form></div>
</div>
