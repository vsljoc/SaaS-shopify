{{-- A store built on the platform, drawn as an interface fragment for the sign-in aside (same demo as the home page). --}}
<div class="ui-site" data-ui role="img" aria-label="A store built on {{ config('platform.name') }}: Kora Ceramics on the Modern Store template, with a hero picture and four products">
    <div class="ui-site__bar"><span>Free delivery on orders over ₹1,500</span><span>kora-ceramics.studiosites.in</span></div>
    <div class="ui-site__head"><span class="ui-site__brand">Kora Ceramics</span><nav><span>Shop</span><span>About</span><span>Contact</span></nav><span>Cart (2)</span></div>
    <div class="ui-site__hero">
        <div><p class="ui-site__title">Thrown by hand, glazed in small batches.</p><p>Stoneware for the table, made in our Pune studio and shipped across India.</p><span class="ui-site__btn">Shop the collection</span></div>
        <img src="{{ asset('images/demo/bowl-sage.svg') }}" alt="" width="800" height="450" style="background:#dde6e1">
    </div>
    <div class="ui-site__grid">
        <figure><img src="{{ asset('images/demo/mug-ink.svg') }}" alt="" width="400" height="400"><figcaption><span>Ink mug</span><span>₹890</span></figcaption></figure>
        <figure><img src="{{ asset('images/demo/vase-sand.svg') }}" alt="" width="400" height="400"><figcaption><span>Sand vase</span><span>₹1,450</span></figcaption></figure>
        <figure><img src="{{ asset('images/demo/plate-clay.svg') }}" alt="" width="400" height="400"><figcaption><span>Clay plate</span><span>₹1,100</span></figcaption></figure>
        <figure><img src="{{ asset('images/demo/jug-stone.svg') }}" alt="" width="400" height="400"><figcaption><span>Stone jug</span><span>₹1,980</span></figcaption></figure>
    </div>
</div>
