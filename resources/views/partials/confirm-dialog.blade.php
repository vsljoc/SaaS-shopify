{{-- Shared confirmation for forms with data-confirm="…" (see resources/js/platform.js). --}}
<dialog class="dialog" id="confirm-dialog" aria-labelledby="confirm-title">
    <form method="dialog">
        <div class="dialog__body">
            <h2 id="confirm-title">Please confirm</h2>
            <p data-confirm-text></p>
        </div>
        <div class="dialog__foot">
            <button class="btn btn--secondary" value="cancel" data-confirm-cancel data-no-pending>Cancel</button>
            <button class="btn" value="ok" data-confirm-ok data-no-pending>Confirm</button>
        </div>
    </form>
</dialog>
