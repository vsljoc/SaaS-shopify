{{-- Shared confirmation for forms with data-confirm="…" (see resources/js/platform.js). --}}
<dialog class="dialog" id="confirm-dialog" aria-labelledby="confirm-title">
    <form method="dialog">
        <div class="dialog__body">
            <x-icon name="alert" />
            <h2 id="confirm-title">Please confirm</h2>
            <p data-confirm-text></p>
            <div class="dialog__type" data-confirm-type hidden><label for="confirm-word">Write <b></b> to go on</label><input class="input" id="confirm-word" type="text" autocomplete="off" spellcheck="false"></div>
        </div>
        <div class="dialog__foot">
            <button class="btn btn--secondary" value="cancel" data-confirm-cancel data-no-pending>Cancel</button>
            <button class="btn" value="ok" data-confirm-ok data-no-pending>Confirm</button>
        </div>
    </form>
</dialog>
