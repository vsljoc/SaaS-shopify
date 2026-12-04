{{-- Contact block: the owner's email, set in each template's voice. --}}
@if ($isEditorial)
    <section class="sf-section sf-section--surface sf-contact" id="contact" aria-labelledby="contact-title">
        <div class="wrap">
            <h2 class="display tpl-ed-contact__title" id="contact-title">Questions about a piece or an order?</h2>
            <a class="sf-contact__line" href="mailto:{{ $email }}">{{ $email }}</a>
        </div>
    </section>
@elseif ($isBusiness)
    <section class="sf-section" id="contact" aria-labelledby="contact-title">
        <div class="wrap">
            <div class="tpl-biz-contact">
                <div>
                    <h2 class="sf-h2 display" id="contact-title">Start a project</h2>
                    <p>Tell us what you need and when you hope to begin, and we will reply by email.</p>
                </div>
                <div class="tpl-biz-contact__act">
                    <a class="sf-contact__line" href="mailto:{{ $email }}">{{ $email }}</a>
                    <a class="sf-btn" href="mailto:{{ $email }}">Write to us</a>
                </div>
            </div>
        </div>
    </section>
@elseif ($isCreative)
    <section class="sf-section tpl-cr-contact" id="contact" aria-labelledby="contact-title">
        <div class="wrap">
            <h2 id="contact-title">Have a project in mind? Write to</h2>
            <a class="sf-contact__line display" href="mailto:{{ $email }}">{{ $email }}</a>
        </div>
    </section>
@else
    <section class="sf-section sf-section--ink sf-contact" id="contact" aria-labelledby="contact-title">
        <div class="wrap">
            <div>
                <h2 class="sf-h2 display tpl-contact__lead" id="contact-title">Questions about an order or a piece?</h2>
                <a class="sf-contact__line" href="mailto:{{ $email }}">{{ $email }}</a>
            </div>
            <a class="sf-btn tpl-btn-invert" href="mailto:{{ $email }}">Write to us</a>
        </div>
    </section>
@endif
