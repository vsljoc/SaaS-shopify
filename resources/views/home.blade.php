@extends('layouts.public')
@section('title', 'A shop or a site at your own address')
@section('description', 'Open an online store or a business website on your own address. Pick a template, make it yours, publish.')
@php($platformDomain = config('tenancy.platform_domain'))
@section('content')
<!-- Hero: the visitor's own address is a word in the sentence -->
  <section class="mk-hero" aria-labelledby="hero-title">
    <div class="wrap">
      <h1 id="hero-title">
        <span class="line"><span>A shop or a site,</span></span>
        <span class="line"><span>at <span class="mk-slot" aria-hidden="true"><b data-address-out="hero">kora-ceramics</b><span>.{{ $platformDomain }}</span></span><span class="sr-only">your own address</span></span></span>
      </h1>
      <p class="mk-hero__sub">Open an online store or a business website on its own address. Pick a template, change the words, colours and pictures, and publish when it looks right.</p>
      <form class="mk-try" action="{{ route('auth.register.show') }}">
        <div class="field">
          <label class="label" for="try-name">Your business name</label>
          <input class="input" id="try-name" name="name" value="Kora Ceramics" maxlength="20" autocomplete="organization" data-address-input="hero" data-fallback="yourname">
        </div>
        <button class="btn btn--action btn--lg" type="submit">Create your site</button>
        <a class="btn btn--ghost btn--lg" href="#templates">See the templates</a>
      </form>
    </div>

    <div class="mk-hero__stage">
      <div class="wrap">
        <div class="ui-site" data-ui aria-label="Preview of a store built on the Modern Store template">
          <div class="ui-site__bar"><span>Free delivery on orders over ₹1,500</span><span>kora-ceramics.{{ $platformDomain }}</span></div>
          <div class="ui-site__head"><span class="ui-site__brand" data-name-out="hero" data-default="Kora Ceramics">Kora Ceramics</span><nav><span>Shop</span><span>About</span><span>Contact</span></nav><span>Cart (2)</span></div>
          <div class="ui-site__hero">
            <div><h2>Thrown by hand, glazed in small batches.</h2><p>Stoneware for the table, made in our Pune studio and shipped across India.</p><a class="ui-site__btn" href="#">Shop the collection</a></div>
            <img src="{{ asset('images/demo/bowl-sage.svg') }}" alt="Sage glazed serving bowl" width="800" height="450" style="background:#dde6e1">
          </div>
          <div class="ui-site__grid">
            <figure><img src="{{ asset('images/demo/mug-ink.svg') }}" alt="Ink blue mug" width="400" height="400"><figcaption><span>Ink mug</span><span>₹890</span></figcaption></figure>
            <figure><img src="{{ asset('images/demo/vase-sand.svg') }}" alt="Sand bud vase" width="400" height="400"><figcaption><span>Sand vase</span><span>₹1,450</span></figcaption></figure>
            <figure><img src="{{ asset('images/demo/plate-clay.svg') }}" alt="Clay rimmed plate" width="400" height="400"><figcaption><span>Clay plate</span><span>₹1,100</span></figcaption></figure>
            <figure><img src="{{ asset('images/demo/jug-stone.svg') }}" alt="Stone pouring jug" width="400" height="400"><figcaption><span>Stone jug</span><span>₹1,980</span></figcaption></figure>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- How it works: one bar, stages sized by how long they take -->
  <section class="mk-section mk-section--navy reveal-ready" aria-labelledby="how-title">
    <div class="wrap">
      <h2 class="mk-h2 reveal" id="how-title">From sign-up to live</h2>
      <div class="mk-bar" data-ui>
        <div class="mk-bar__seg reveal" style="--grow:1"><strong>Two minutes</strong><p>First, an account and a confirmed email.</p></div>
        <div class="mk-bar__seg reveal" style="--grow:1"><strong>One minute</strong><p>Then a name, an address and a template.</p></div>
        <div class="mk-bar__seg reveal" style="--grow:.7"><strong>Seconds</strong><p>We set up the site and its own database.</p></div>
        <div class="mk-bar__seg reveal" style="--grow:4"><strong>An afternoon</strong><p>Finally, your words, colours, pictures and products, previewed in private until you publish.</p></div>
      </div>
    </div>
  </section>

  <!-- Two kinds of site, equal choice -->
  <section class="mk-section reveal-ready" id="kinds" aria-labelledby="kinds-title">
    <div class="wrap">
      <h2 class="mk-h2 reveal" id="kinds-title">Two kinds of site</h2>
      <p class="mk-lead reveal">Choose what you are building. The admin, the templates and the tools follow that choice.</p>
      <div class="mk-kinds">
        <article class="mk-kind reveal">
          <h3 class="mk-h3">An online store</h3>
          <p>For products people buy: a catalogue, a cart and orders you can follow from paid to delivered.</p>
          <ul>
            <li>Products with photos, prices in rupees and stock counts</li>
            <li>Cart, checkout and an order confirmation for every buyer</li>
            <li>Customer accounts with order history and reviews</li>
            <li>An orders desk to move each order through its status</li>
          </ul>
          <a class="btn" href="{{ route('auth.register.show') }}">Start a store</a>
        </article>
        <article class="mk-kind mk-kind--dark reveal">
          <h3 class="mk-h3">A business website</h3>
          <p>For services and portfolios: say what you do, show the work, and let people get in touch.</p>
          <ul>
            <li>Case studies or projects, each with its own page</li>
            <li>An about section and contact details you control</li>
            <li>Drafts stay private until you publish them</li>
            <li>Two layouts: a service business or a creative studio</li>
          </ul>
          <a class="btn btn--secondary" href="{{ route('auth.register.show') }}">Start a website</a>
        </article>
      </div>
    </div>
  </section>

  <!-- Templates: the real renderer, two per kind -->
  <section class="mk-section mk-section--white reveal-ready" id="templates" aria-labelledby="tpl-title">
    <div class="wrap">
      <h2 class="mk-h2 reveal" id="tpl-title">Four templates to start from</h2>
      <p class="mk-lead reveal">Each one is a working site you can preview before you choose. Switch later without losing your words or products.</p>
      <div class="mk-templates">
        <article class="mk-template reveal"><div class="mk-template__shot"><img src="{{ asset('images/templates/ecommerce-modern-store.png') }}" alt="Modern Store template home page" width="720" height="900" loading="lazy"></div><h3>Modern Store</h3><p>A crisp catalogue for shops with a broad range.</p><a class="link" href="{{ route('templates.preview', 'ecommerce-modern-store') }}">Preview the store</a></article>
        <article class="mk-template reveal"><div class="mk-template__shot"><img src="{{ asset('images/templates/ecommerce-editorial-boutique.png') }}" alt="Editorial Boutique template home page" width="720" height="900" loading="lazy"></div><h3>Editorial Boutique</h3><p>Image-led collections for a focused brand.</p><a class="link" href="{{ route('templates.preview', 'ecommerce-editorial-boutique') }}">Preview the store</a></article>
        <article class="mk-template reveal"><div class="mk-template__shot"><img src="{{ asset('images/templates/dynamic-business-professional.png') }}" alt="Business Professional template home page" width="720" height="900" loading="lazy"></div><h3>Business Professional</h3><p>A service company with a direct way to enquire.</p><a class="link" href="{{ route('templates.preview', 'dynamic-business-professional') }}">Preview the website</a></article>
        <article class="mk-template reveal"><div class="mk-template__shot"><img src="{{ asset('images/templates/dynamic-creative-portfolio.png') }}" alt="Creative Portfolio template home page" width="720" height="900" loading="lazy"></div><h3>Creative Portfolio</h3><p>A typographic showcase for studios and freelancers.</p><a class="link" href="{{ route('templates.preview', 'dynamic-creative-portfolio') }}">Preview the website</a></article>
      </div>
    </div>
  </section>

  <!-- What you get, on one axis with pictures in the margin -->
  <section class="mk-section reveal-ready" aria-labelledby="tools-title">
    <div class="wrap mk-axis">
      <h2 class="mk-h2 reveal" id="tools-title">Everything in one admin</h2>
      <div class="mk-rows">
        <div class="mk-row reveal">
          <div><h3>Shape the design</h3><p>Seven tested colour presets, your logo, a hero picture framed on the point you choose, and sections in the order you want.</p></div>
          <div class="mk-row__pic" style="--w:300px" data-ui><img src="{{ asset('images/demo/vase-sand.svg') }}" alt="" width="300" height="300"></div>
        </div>
        <div class="mk-row reveal">
          <div><h3>Run the shop</h3><p>Add products with photos, set stock, and work through new orders from one list with the right status on each.</p></div>
          <div class="mk-row__pic" style="--w:220px" data-ui><img src="{{ asset('images/demo/cups-stack.svg') }}" alt="" width="220" height="220"></div>
        </div>
        <div class="mk-row reveal">
          <div><h3>Bring your team</h3><p>Invite an admin to manage with you or staff to help day to day. Remove access in one step.</p></div>
          <div class="mk-row__pic" style="--w:340px" data-ui><img src="{{ asset('images/demo/studio-window.svg') }}" alt="" width="340" height="340"></div>
        </div>
        <div class="mk-row reveal">
          <div><h3>Keep it separate</h3><p>Each site keeps its products, orders and customers in its own database, apart from every other site.</p></div>
          <div class="mk-row__pic" style="--w:200px" data-ui><img src="{{ asset('images/demo/paper-diptych.svg') }}" alt="" width="200" height="200"></div>
        </div>
      </div>
    </div>
  </section>

  <!-- Pricing as one sentence -->
  <section class="mk-section mk-section--sky2 reveal-ready" id="pricing" aria-labelledby="price-title">
    <div class="wrap">
      <h2 class="mk-price reveal" id="price-title">Your first site costs <span class="mk-price__fig">₹0</span> today.</h2>
      <div class="mk-price__foot">
        <p class="reveal">Create, design and publish without a card. Paid plans billed in INR or USD will add more room and features; we will show their prices here before they start.</p>
        <a class="btn btn--lg reveal" href="{{ route('auth.register.show') }}">Create your site</a>
      </div>
    </div>
  </section>

  <!-- Questions, all answers open -->
  <section class="mk-section mk-section--white reveal-ready" id="questions" aria-labelledby="faq-title">
    <div class="wrap">
      <div class="mk-faq">
        <div class="mk-faq__row mk-faq__row--head reveal"><h2 class="mk-faq__q" id="faq-title">Questions</h2></div>
        <div class="mk-faq__row reveal"><h3 class="mk-faq__q">What address will my site have?</h3><p class="mk-faq__a">A name of your choosing on our domain, such as kora-ceramics.{{ $platformDomain }}. Connecting a domain you already own comes later.</p></div>
        <div class="mk-faq__row reveal"><h3 class="mk-faq__q">Can I change the template later?</h3><p class="mk-faq__a">Yes. Switch in the editor and preview the result in private; your words, products and projects stay where they are.</p></div>
        <div class="mk-faq__row reveal"><h3 class="mk-faq__q">Do visitors see my unfinished work?</h3><p class="mk-faq__a">No. You edit a draft and preview it privately. Visitors only see the version you publish.</p></div>
        <div class="mk-faq__row reveal"><h3 class="mk-faq__q">Who can help me run the site?</h3><p class="mk-faq__a">Invite people by email as an admin or as staff. They sign in with their own account and you can remove them at any time.</p></div>
        <div class="mk-faq__row reveal"><h3 class="mk-faq__q">How do buyers pay my store?</h3><p class="mk-faq__a">You connect your own payment account in the store's payment settings, so payments go to you, separate from your Studio subscription.</p></div>
      </div>
    </div>
  </section>

  <!-- Closing choice -->
  <section class="mk-ask" aria-labelledby="ask-title">
    <h2 id="ask-title"><span>Store or</span><span>website?</span></h2>
    <div class="mk-ask__choice">
      <div class="row"><a class="btn btn--action btn--lg" href="{{ route('auth.register.show') }}">Start a store</a><span class="or">or</span><a class="btn btn--secondary btn--lg" href="{{ route('auth.register.show') }}">Start a website</a></div>
      <p>Either way you get an account, a private draft and your own address.</p>
    </div>
  </section>
@endsection
