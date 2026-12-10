<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }}{{ $value('site_tagline') ? ' — '.$value('site_tagline') : '' }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit($value('site_hero_text') ?: $about->first() ?: $name, 160) }}">
    <meta property="og:title" content="{{ $name }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit($value('site_hero_text'), 160) }}">
    @if ($heroImageUrl)
        <meta property="og:image" content="{{ $heroImageUrl }}">
    @endif
    @if ($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|instrument-serif:400i&display=swap">
    <style>
        :root {
            --brand: {{ $primaryColor }};
            --brand-dark: color-mix(in oklab, var(--brand) 78%, #000);
            --brand-soft: color-mix(in oklab, var(--brand) 9%, #fff);
            --ink: #0f172a; --muted: #475569; --line: #e2e8f0; --bg: #f8fafc;
            --radius: 18px;
            --navy: color-mix(in oklab, var(--brand) 30%, #0a1a3d);
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; background: #fff; color: var(--ink); font: 16px/1.65 "Instrument Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
        a { color: inherit; }
        img { max-width: 100%; display: block; }
        .wrap { width: min(1160px, 100% - 32px); margin-inline: auto; }
        .btn { display: inline-flex; align-items: center; gap: .5rem; padding: .8rem 1.35rem; border-radius: 999px; font-weight: 600; text-decoration: none; transition: transform .15s, background .15s, box-shadow .15s; }
        .btn:hover { transform: translateY(-1px); }
        .btn-primary { background: var(--brand); color: #fff; box-shadow: 0 10px 24px -10px var(--brand); }
        .btn-primary:hover { background: var(--brand-dark); }
        .btn-ghost { background: #fff; color: var(--ink); border: 1px solid var(--line); }
        .eyebrow { display: inline-block; margin-bottom: .75rem; color: var(--brand); font-size: .8rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
        h1, h2, h3 { line-height: 1.15; letter-spacing: -.02em; margin: 0; }
        h2 { font-size: clamp(1.75rem, 3.5vw, 2.5rem); }
        .lead { color: var(--muted); font-size: 1.1rem; }
        section { padding: clamp(56px, 9vw, 104px) 0; }

        /* En-tête */
        .topbar { position: sticky; top: 0; z-index: 20; background: rgb(255 255 255 / .86); backdrop-filter: saturate(1.6) blur(12px); border-bottom: 1px solid rgb(226 232 240 / .7); }
        .topbar .wrap { display: flex; align-items: center; gap: 24px; height: 72px; }
        .brand { display: flex; align-items: center; gap: .75rem; font-weight: 700; font-size: 1.1rem; text-decoration: none; }
        .brand img { width: 44px; height: 44px; object-fit: contain; }
        .brand .mark { display: grid; place-items: center; width: 40px; height: 40px; border-radius: 12px; background: var(--brand); color: #fff; font-weight: 700; }
        .nav { display: flex; gap: 1.75rem; margin-left: auto; font-size: .95rem; color: var(--muted); }
        .nav a { text-decoration: none; }
        .nav a:hover { color: var(--ink); }
        .topbar .btn { padding: .6rem 1.1rem; font-size: .9rem; }
        @media (max-width: 860px) { .nav { display: none; } .topbar .btn { margin-left: auto; } }

        /* Accueil */
        .hero { --navy: color-mix(in oklab, var(--brand) 30%, #0a1a3d); position: relative; padding: clamp(32px, 5vw, 64px) 0 clamp(40px, 5vw, 64px); background: linear-gradient(180deg, #fff, #f5f8fd); overflow: hidden; }
        .hero-grid { display: grid; gap: clamp(24px, 3vw, 40px); grid-template-columns: 1fr 1.08fr; align-items: center; }
        .hero-text { position: relative; z-index: 3; }
        .hero-kicker { display: flex; align-items: center; gap: 1rem; margin-bottom: 1.4rem; color: var(--navy); font-size: 1rem; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; }
        .hero-kicker::before, .hero-kicker::after { content: ""; height: 1.5px; background: var(--navy); }
        .hero-kicker::before { width: 56px; }
        .hero-kicker::after { flex: 1; max-width: 200px; }
        .hero-kicker svg { width: 34px; height: 34px; }
        .hero h1 { color: var(--navy); font-size: clamp(2.6rem, 5.4vw, 4.6rem); font-weight: 700; line-height: 1.02; letter-spacing: -.045em; }
        .hero h1 em { font-family: "Instrument Serif", Georgia, serif; font-style: italic; font-weight: 400; color: var(--brand); letter-spacing: -.02em; font-size: 1.08em; }
        .hero .lead { margin: 1.4rem 0 2.2rem; max-width: 30rem; color: #4a5a78; font-size: 1.2rem; line-height: 1.5; }


        .hero-visual { position: relative; z-index: 1; padding: 4% 3% 6% 0; }
        .hero-blob { position: absolute; z-index: 0; inset: -6% -8% -4% -14%; color: color-mix(in oklab, var(--brand) 18%, #fff); }
        .hero-blob svg { width: 100%; height: 100%; }
        .hero-frame-wrap { position: relative; z-index: 1; filter: drop-shadow(0 30px 40px rgb(15 35 80 / .28)); }
        .hero-frame { position: relative; aspect-ratio: 4 / 2.85; clip-path: url(#hero-shape); background: linear-gradient(135deg, var(--brand), var(--brand-dark)); }
        .hero-frame img { width: 100%; height: 100%; object-fit: cover; }
        .hero-frame .placeholder { position: absolute; inset: 0; display: grid; place-items: center; color: rgb(255 255 255 / .9); }
        .hero-frame .placeholder img { width: 40%; height: auto; object-fit: contain; filter: drop-shadow(0 12px 30px rgb(0 0 0 / .25)); }
        .hero-pill { position: absolute; z-index: 2; top: 11%; left: 11%; display: inline-flex; align-items: center; gap: .7rem; padding: .7rem 1.3rem; border-radius: 999px; background: var(--navy); color: #fff; font-weight: 600; font-size: 1rem; box-shadow: 0 12px 24px -12px rgb(0 0 0 / .5); }
        .hero-badge { position: absolute; z-index: 2; right: 0; bottom: 15%; display: grid; gap: .3rem; padding: .9rem 1.4rem; border-radius: 16px; background: #fff; box-shadow: 0 18px 36px -16px rgb(15 35 80 / .45); font-size: .92rem; }
        .hero-badge strong { display: flex; align-items: center; gap: .5rem; color: var(--navy); font-size: 1.05rem; font-weight: 600; }
        .hero-badge strong svg { color: var(--brand); }
        .hero-badge > span { display: flex; align-items: center; gap: .5rem; color: #475569; }
        .dot { width: 10px; height: 10px; border-radius: 50%; background: #16a34a; box-shadow: 0 0 0 4px #dcfce7; }
        .dot.full { background: #f59e0b; box-shadow: 0 0 0 4px #fef3c7; }

        .hero-bottom { position: relative; z-index: 2; display: flex; align-items: center; justify-content: space-between; gap: 24px; margin-top: clamp(28px, 4vw, 48px); }
        .features { display: flex; padding: .9rem; border-radius: 22px; background: #fff; border: 1px solid #edf1f7; box-shadow: 0 20px 40px -34px rgb(15 35 80 / .35); }
        .features div { display: flex; align-items: center; gap: 1.1rem; padding: 0 2.2rem 0 0; }
        .features div + div { padding-left: 2.2rem; border-left: 1.5px solid #e6ebf3; }
        .features i { display: grid; place-items: center; width: 70px; height: 70px; border-radius: 16px; background: #f3f6fb; color: var(--brand); }
        .features span { color: var(--navy); font-size: 1.1rem; font-weight: 500; line-height: 1.3; }
        .hero-link { display: inline-flex; align-items: center; gap: .75rem; margin-right: 3%; padding-bottom: .4rem; border-bottom: 2px solid var(--brand); color: var(--brand); font-weight: 600; font-size: 1.25rem; text-decoration: none; white-space: nowrap; }
        .hero-link svg { transition: transform .15s; }
        .hero-link:hover svg { transform: translateX(4px); }

        @media (max-width: 1060px) {
            .hero-grid { grid-template-columns: 1fr; }
            .hero-bottom { flex-direction: column; align-items: flex-start; }
        }
        @media (max-width: 680px) {
            .features { flex-direction: column; gap: .9rem; width: 100%; }
            .features div, .features div + div { padding: 0; border-left: 0; }
            .features i { width: 56px; height: 56px; }
        }

        /* Sections */
        .section-head { max-width: 40rem; margin-bottom: 2.5rem; }
        .section-head p { margin: .75rem 0 0; }

        #apropos { background: linear-gradient(180deg, #f5f8fd, #fff); }
        .about { display: grid; gap: clamp(32px, 4vw, 56px); grid-template-columns: 1fr 1fr; align-items: center; }
        .about-kicker { display: flex; align-items: center; gap: 1rem; margin-bottom: 1.2rem; color: var(--brand); font-size: .95rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; }
        .about-kicker::before, .about-kicker::after { content: ""; height: 1.5px; width: 170px; max-width: 30%; background: var(--brand); opacity: .7; }
        .about-kicker::before { order: 1; }
        .about-kicker span { order: 2; }
        .about-kicker::after { order: 3; }
        .about-kicker svg { order: 0; width: 30px; height: 30px; color: var(--navy); }
        .about h2 { color: var(--navy); font-size: clamp(2rem, 4.2vw, 3.3rem); letter-spacing: -.04em; line-height: 1.08; }
        .about h2 em { font-family: "Instrument Serif", Georgia, serif; font-style: italic; font-weight: 400; color: var(--brand); font-size: 1.1em; letter-spacing: -.01em; }
        .about p { margin: 1.3rem 0 0; max-width: 36rem; color: #4a5a78; font-size: 1.05rem; line-height: 1.6; }
        .about-address { display: flex; align-items: center; gap: .6rem; margin-top: 1.6rem; color: var(--navy); font-size: 1.05rem; font-weight: 500; }
        .about-address svg { color: var(--brand); }
        .about-visual { position: relative; padding: 4% 0 6% 2%; }
        .about-visual .hero-blob { inset: -4% -6% -8% -8%; }
        .about-frame { position: relative; aspect-ratio: 4 / 1.95; clip-path: url(#hero-shape); background: linear-gradient(135deg, var(--brand), var(--brand-dark)); display: grid; place-items: center; color: rgb(255 255 255 / .9); }
        .about-frame img { width: 100%; height: 100%; object-fit: cover; }
        @media (max-width: 960px) { .about { grid-template-columns: 1fr; } }

        .section-title { display: grid; justify-items: center; gap: .4rem; margin: 0 auto 2.2rem; max-width: 52rem; text-align: center; }
        .section-title .script { display: flex; align-items: center; gap: 2rem; width: 100%; color: var(--brand); font-family: "Instrument Serif", Georgia, serif; font-style: italic; font-size: clamp(2.2rem, 4vw, 3rem); line-height: 1; white-space: nowrap; }
        .section-title .script::before, .section-title .script::after { content: ""; flex: 1; height: 1.5px; background: var(--brand); opacity: .7; }
        .section-title h2 { color: var(--navy); font-size: clamp(1.7rem, 3.4vw, 2.6rem); }
        .section-title p { margin: .3rem 0 0; color: #5b6b86; font-size: 1.15rem; }

        .type-filters { display: flex; flex-wrap: wrap; justify-content: center; gap: .8rem; margin-bottom: 2.2rem; }
        .type-filters button { display: inline-flex; align-items: center; gap: .7rem; padding: .75rem 1.6rem; border-radius: 999px; border: 1px solid #dfe5ef; background: #fff; color: var(--navy); font: inherit; font-weight: 500; cursor: pointer; box-shadow: 0 8px 20px -16px rgb(15 35 80 / .4); transition: background .15s, color .15s, border-color .15s; }
        .type-filters button svg { color: var(--brand); }
        .type-filters button:hover { border-color: var(--brand); }
        .type-filters button[aria-pressed="true"] { background: var(--navy); border-color: var(--navy); color: #fff; }
        .type-filters button[aria-pressed="true"] svg { color: #fff; }

        .rooms { display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); }
        .room { display: flex; flex-direction: column; overflow: hidden; border-radius: 20px; background: #fff; box-shadow: 0 18px 40px -26px rgb(15 35 80 / .4); transition: box-shadow .2s, transform .2s; }
        .room[hidden] { display: none; }
        .room:hover { transform: translateY(-4px); box-shadow: 0 28px 50px -26px rgb(15 35 80 / .5); }
        .room .photo { position: relative; aspect-ratio: 4 / 2.85; background: var(--brand-soft); display: grid; place-items: center; color: var(--brand); }
        .room .photo img { width: 100%; height: 100%; object-fit: cover; }
        .photo-fallback { --from: #3b82f6; --to: #1e3a8a; position: absolute; inset: 0; display: grid; place-items: center; overflow: hidden; background: radial-gradient(120% 90% at 20% 0%, color-mix(in oklab, var(--from) 70%, #fff), transparent 60%), linear-gradient(140deg, var(--from), var(--to)); color: #fff; }
        .photo-fallback::before, .photo-fallback::after { content: ""; position: absolute; border-radius: 50%; background: rgb(255 255 255 / .12); }
        .photo-fallback::before { width: 70%; aspect-ratio: 1; right: -18%; top: -30%; }
        .photo-fallback::after { width: 120%; height: 45%; left: -10%; bottom: -28%; background: rgb(255 255 255 / .16); }
        .photo-fallback span { position: relative; z-index: 1; display: grid; place-items: center; width: 112px; height: 112px; margin-bottom: 8%; border-radius: 30px; background: rgb(255 255 255 / .18); border: 1px solid rgb(255 255 255 / .35); backdrop-filter: blur(6px); box-shadow: 0 20px 40px -20px rgb(0 0 0 / .45); transition: transform .3s; }
        .room:hover .photo-fallback span { transform: scale(1.06) rotate(-3deg); }
        .photo-fallback[data-theme="home"] { --from: #38bdf8; --to: #0369a1; }
        .photo-fallback[data-theme="flat"] { --from: #6366f1; --to: #312e81; }
        .photo-fallback[data-theme="business"] { --from: #14b8a6; --to: #115e59; }
        .photo-fallback[data-theme="land"] { --from: #84cc16; --to: #3f6212; }
        .photo-fallback[data-theme="vehicle"] { --from: #64748b; --to: #1e293b; }
        .photo-fallback[data-theme="equipment"] { --from: #f59e0b; --to: #9a3412; }
        .photo-fallback[data-theme="other"] { --from: var(--brand); --to: var(--brand-dark); }
        .type-pill { position: absolute; left: 12px; bottom: 12px; display: inline-flex; align-items: center; gap: .55rem; padding: .55rem 1.1rem; border-radius: 999px; background: #fff; color: var(--navy); font-size: .95rem; font-weight: 500; box-shadow: 0 8px 20px -10px rgb(15 35 80 / .45); }
        .type-pill svg { color: var(--brand); }
        .room .body { display: flex; flex-direction: column; gap: .6rem; padding: 1.2rem 1.4rem 1.4rem; flex: 1; }
        .room h3 { font-size: 1.15rem; color: var(--navy); }
        .room .meta { color: var(--muted); font-size: .92rem; }
        .price { margin-top: auto; padding-top: .75rem; border-top: 1px dashed var(--line); }
        .price strong { font-size: 1.35rem; color: var(--brand); }
        .price span { color: var(--muted); font-size: .9rem; }
        .chip { align-self: flex-start; padding: .2rem .65rem; border-radius: 999px; font-size: .78rem; font-weight: 600; background: #dcfce7; color: #166534; }
        .chip.full { background: #f1f5f9; color: var(--muted); }

        .services-section { position: relative; overflow: hidden; background: radial-gradient(700px 500px at 95% 10%, color-mix(in oklab, var(--brand) 12%, #fff), transparent 70%), linear-gradient(180deg, #f5f8fd, #fff); }
        .services-section .wrap { position: relative; z-index: 1; }
        .services-deco { position: absolute; right: -40px; top: 40px; width: min(440px, 40vw); color: color-mix(in oklab, var(--brand) 12%, #fff); pointer-events: none; }
        .services-head { margin-bottom: 2.4rem; }
        .services-head h2 { color: var(--navy); font-size: clamp(2.1rem, 4.6vw, 3.6rem); letter-spacing: -.04em; }
        .services-head h2 em { font-family: "Instrument Serif", Georgia, serif; font-style: italic; font-weight: 400; color: var(--brand); font-size: 1.12em; letter-spacing: -.01em; }
        .services-head p { margin: .9rem 0 0; color: #4a5a78; font-size: 1.15rem; font-weight: 500; }
        .services { display: grid; gap: 1.4rem; grid-template-columns: repeat(2, 1fr); }
        .service { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1rem; padding: .5rem; border-radius: 22px; background: #fff; border: 1px solid #edf1f7; box-shadow: 0 22px 44px -32px rgb(15 35 80 / .4); transition: transform .2s, box-shadow .2s; }
        .service:hover { transform: translateY(-3px); box-shadow: 0 30px 54px -30px rgb(15 35 80 / .5); }
        .service:last-child:nth-child(odd) { grid-column: 1 / -1; grid-template-columns: 1fr 1.6fr; }
        .service-text { display: flex; flex-direction: column; align-items: flex-start; padding: 1rem .25rem 1rem 1rem; }
        .service .icon { display: grid; place-items: center; width: 62px; height: 62px; margin-bottom: 1.1rem; border-radius: 16px; background: #eef3fc; color: var(--brand); }
        .service h3 { color: var(--navy); font-size: 1.3rem; letter-spacing: -.02em; margin-bottom: .45rem; }
        .service p { margin: 0 0 1.1rem; color: #5b6b86; font-size: 1rem; line-height: 1.5; }
        .service-arrow { display: grid; place-items: center; width: 40px; height: 40px; margin-top: auto; border-radius: 50%; background: var(--navy); color: #fff; transition: background .15s, transform .15s; }
        .service-arrow:hover { background: var(--brand); transform: translateX(3px); }
        .service-media { position: relative; min-height: 220px; overflow: hidden; border-radius: 18px; background: var(--brand-soft); }
        .service-media img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; transition: transform .5s; }
        .service:hover .service-media img { transform: scale(1.05); }
        .service-media .photo-fallback span { width: 96px; height: 96px; margin: 0; border-radius: 26px; }
        .services-cta { display: flex; justify-content: center; margin-top: 2.4rem; }
        .services-cta .btn { padding: 1rem 1.9rem; background: var(--navy); color: #fff; box-shadow: 0 16px 30px -16px rgb(10 26 61 / .6); }
        .services-cta .btn:hover { background: var(--brand); }
        @media (max-width: 860px) {
            .services { grid-template-columns: 1fr; }
            .service:last-child:nth-child(odd) { grid-template-columns: 1fr 1.15fr; }
        }
        @media (max-width: 560px) {
            .service, .service:last-child:nth-child(odd) { grid-template-columns: 1fr; }
            .service-media { min-height: 180px; order: -1; }
        }

        .gallery { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); }
        .gallery a { display: block; aspect-ratio: 4 / 3; border-radius: 14px; overflow: hidden; background: var(--bg); }
        .gallery img { width: 100%; height: 100%; object-fit: cover; transition: transform .4s; }
        .gallery a:hover img { transform: scale(1.04); }

        .contact { display: grid; gap: 1.5rem; grid-template-columns: 1.1fr .9fr; padding: clamp(28px, 5vw, 56px); border-radius: 28px; background: linear-gradient(135deg, var(--brand), var(--brand-dark)); color: #fff; }
        .contact h2 { color: #fff; }
        .contact .lead { color: rgb(255 255 255 / .82); }
        .contact ul { list-style: none; margin: 0; padding: 0; display: grid; gap: .9rem; }
        .contact li { display: flex; gap: .75rem; align-items: flex-start; padding: .9rem 1rem; border-radius: 14px; background: rgb(255 255 255 / .1); }
        .contact li small { display: block; color: rgb(255 255 255 / .7); font-size: .8rem; }
        .contact a { text-decoration: none; }
        .contact .btn { background: #fff; color: var(--brand-dark); }
        @media (max-width: 860px) { .contact { grid-template-columns: 1fr; } }

        footer { padding: 32px 0 40px; color: var(--muted); font-size: .9rem; }
        footer .wrap { display: flex; flex-wrap: wrap; gap: 12px 24px; justify-content: space-between; border-top: 1px solid var(--line); padding-top: 24px; }
        footer nav { display: flex; gap: 1.25rem; flex-wrap: wrap; }
        footer a { text-decoration: none; }
        footer a:hover { color: var(--ink); }
        svg { flex: none; }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; scroll-behavior: auto !important; } }
    </style>
</head>
<body>
@php
    $initial = mb_strtoupper(mb_substr($name, 0, 1));
@endphp

<header class="topbar">
    <div class="wrap">
        <a class="brand" href="{{ route('home') }}">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="">
            @else
                <span class="mark">{{ $initial }}</span>
            @endif
            <span>{{ $name }}</span>
        </a>
        <nav class="nav" aria-label="Navigation principale">
            <a href="#apropos">À propos</a>
            <a href="#biens">Nos biens</a>
            <a href="#services">Services</a>
            @if ($galleryUrls->isNotEmpty())
                <a href="#galerie">Galerie</a>
            @endif
            <a href="#contact">Contact</a>
        </nav>
        <a class="btn btn-primary" href="#contact">Nous contacter</a>
    </div>
</header>

<main>
    @php
        $houseIcon = '<svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5 1.5 11.6l1.3 1.5L4.5 11.7V21.5h6v-6h3v6h6v-9.8l1.7 1.4 1.3-1.5L18 8.3V4h-3v1.7z"/></svg>';
        $pinIcon = '<svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>';
        $heroTitle = preg_replace('/\*(.+?)\*/u', '<em>$1</em>', e($value('site_hero_title')));
    @endphp
    <section class="hero">
        <svg width="0" height="0" style="position: absolute" aria-hidden="true">
            <clipPath id="hero-shape" clipPathUnits="objectBoundingBox">
                <path d="M0.2,0 L0.93,0 Q1,0 1,0.09 L1,0.9 Q1,1 0.93,1 L0.08,1 Q0.015,1 0.006,0.91 L0.002,0.86 Q0,0.82 0.01,0.78 L0.13,0.08 Q0.145,0 0.2,0 Z"/>
            </clipPath>
        </svg>
        <div class="wrap hero-grid">
            <div class="hero-text">
                <div class="hero-kicker">{!! $houseIcon !!}<span>{{ $value('site_tagline') ?: 'Location de biens' }}</span></div>
                <h1>{!! $heroTitle !!}</h1>
                @if ($value('site_hero_text'))
                    <p class="lead">{{ $value('site_hero_text') }}</p>
                @endif
            </div>
            <div class="hero-visual">
                <div class="hero-blob">
                    <svg viewBox="0 0 600 500" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M120 40C220-10 420 10 520 30c70 14 90 90 75 170-12 70-10 150-60 210-60 70-200 90-320 80C110 480 30 440 10 360-10 280 40 230 60 160 75 100 70 65 120 40Z"/></svg>
                </div>
                <div class="hero-frame-wrap">
                    <div class="hero-frame">
                        @if ($heroImageUrl)
                            <img src="{{ $heroImageUrl }}" alt="{{ $name }}">
                        @else
                            <div class="placeholder">
                                @if ($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="">
                                @else
                                    <svg width="120" height="120" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V21H3z"/><path d="M9 21v-6h6v6"/></svg>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
                <div class="hero-pill">{!! $houseIcon !!}{{ $offersShortTerm ? 'Location de vacances' : 'Location longue durée' }}</div>
                @if ($mainCity || $showAvailability)
                    <div class="hero-badge">
                        @if ($mainCity)
                            <strong>{!! $pinIcon !!}{{ $mainCity }}, Tunisie</strong>
                        @endif
                        @if ($showAvailability)
                            <span>
                                <span @class(['dot', 'full' => $stats['free'] === 0])></span>
                                {{ $stats['free'] > 0 ? $stats['free'].' bien(s) libre(s) aujourd\'hui' : 'Tout est loué actuellement' }}
                            </span>
                        @endif
                    </div>
                @endif
            </div>
        </div>
        <div class="wrap hero-bottom">
            <div class="features">
                <div>
                    <i><svg width="40" height="40" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 1.5 3.5 4.8v6.1c0 5.3 3.6 10.2 8.5 11.6 4.9-1.4 8.5-6.3 8.5-11.6V4.8zm-1.3 15-4-4 1.5-1.5 2.5 2.5 5.6-5.6 1.5 1.5z"/></svg></i>
                    <span>Réservation<br>sécurisée</span>
                </div>
                <div>
                    <i><svg width="40" height="40" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a9 9 0 0 0-9 9v6a3 3 0 0 0 3 3h1.5v-8H5v-1a7 7 0 0 1 14 0v1h-2.5v8H18v.5a1.5 1.5 0 0 1-1.5 1.5H13v2h3.5a3.5 3.5 0 0 0 3.5-3.5v-.9A3 3 0 0 0 21 17v-6a9 9 0 0 0-9-9Z"/></svg></i>
                    <span>Assistance<br>7j/7</span>
                </div>
                <div>
                    <i><svg width="44" height="44" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M1 8.5 4.5 5l3 1.2L10.6 5c.7-.3 1.5-.2 2.1.3l5.8 5.2c.6.6.7 1.5.2 2.1-.5.6-1.4.7-2 .2l-.4-.3c.5.6.4 1.5-.2 2-.6.5-1.4.5-2-.1l-.3-.3c.4.6.3 1.4-.3 1.9-.6.5-1.4.4-1.9-.1l-.3-.3c.3.6.1 1.3-.4 1.7-.6.5-1.5.4-2-.2L4.5 13H3zM23 8.5 19.5 5l-3.3 1.3 3.5 3.1c1.2 1.1 1.4 2.9.4 4.2l.9-1.6H23zM13.3 7.6l-2.6 1.6c-.6.4-1.4.2-1.8-.4-.4-.6-.2-1.4.4-1.8L12.5 5.4z"/></svg></i>
                    <span>Large choix<br>de biens</span>
                </div>
            </div>
            <a class="hero-link" href="{{ route('home') }}#biens">
                Voir toutes les locations
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16M14 6l6 6-6 6"/></svg>
            </a>
        </div>
    </section>

    @php
        $aboutImageUrl = $galleryUrls->first() ?? $heroImageUrl;
        $typeIcon = function (string $type, int $size = 22): string {
            $path = match ($type) {
                'apartment', 'studio', 'office' => 'M4 2h12v20H4zm2 3v2h2V5zm4 0v2h2V5zM6 9v2h2V9zm4 0v2h2V9zm-4 4v2h2v-2zm4 0v2h2v-2zm-2 4v5h4v-5zm10-9h4v14h-4zm1 2v2h2v-2zm0 4v2h2v-2z',
                'shop', 'warehouse' => 'M3 3h18l1.5 6a3 3 0 0 1-5.5 1.6 3 3 0 0 1-5 0 3 3 0 0 1-5 0A3 3 0 0 1 1.5 9zm1 9.5a4.9 4.9 0 0 0 4-1 4.9 4.9 0 0 0 4 1.2 4.9 4.9 0 0 0 4-1.2 4.9 4.9 0 0 0 4 1V21H4zM9 15v6h6v-6z',
                'vehicle' => 'M5 11l1.6-4.6A2 2 0 0 1 8.5 5h7a2 2 0 0 1 1.9 1.4L19 11a2 2 0 0 1 2 2v5h-2v2h-3v-2H8v2H5v-2H3v-5a2 2 0 0 1 2-2zm2.2 0h9.6l-1.1-3.5H8.3zM6.5 16a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm11 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z',
                'equipment' => 'M21.7 18.6 13 9.9a5.5 5.5 0 0 0-7-7l3.3 3.3-2.8 2.8L3.2 5.7a5.5 5.5 0 0 0 7 7l8.7 8.7a2 2 0 0 0 2.8-2.8zM4.6 21.4 9 17l-2-2-4.4 4.4a1.4 1.4 0 0 0 2 2z',
                'land' => 'M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3zm6-.8v12.3l6 3V8.2z',
                default => 'M12 2.5 1.5 11.6l1.3 1.5L4.5 11.7V21.5h6v-6h3v6h6v-9.8l1.7 1.4 1.3-1.5L18 8.3V4h-3v1.7z',
            };

            return '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="'.$path.'"/></svg>';
        };
        $typeTheme = fn (string $type): string => match ($type) {
            'house', 'villa' => 'home',
            'apartment', 'studio' => 'flat',
            'shop', 'office', 'warehouse' => 'business',
            'land' => 'land',
            'vehicle' => 'vehicle',
            'equipment' => 'equipment',
            default => 'other',
        };
    @endphp
    <section id="apropos">
        <div class="wrap about">
            <div>
                <div class="about-kicker">{!! $houseIcon !!}<span>À propos</span></div>
                <h2>Des biens entretenus,<br>une <em>location simple</em></h2>
                @forelse ($about as $paragraph)
                    <p>{{ $paragraph }}</p>
                @empty
                    <p>{{ $name }} propose à la location des maisons, appartements, locaux professionnels et biens mobiliers, au mois ou à la journée, avec un interlocuteur unique du contrat jusqu'à la restitution.</p>
                @endforelse
                @if ($address)
                    <div class="about-address">{!! $pinIcon !!}<span>@if ($value('site_map_url'))<a href="{{ $value('site_map_url') }}" target="_blank" rel="noopener" style="text-decoration: none">{{ $address }}</a>@else{{ $address }}@endif</span></div>
                @endif
            </div>
            <div class="about-visual">
                <div class="hero-blob">
                    <svg viewBox="0 0 600 500" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M120 40C220-10 420 10 520 30c70 14 90 90 75 170-12 70-10 150-60 210-60 70-200 90-320 80C110 480 30 440 10 360-10 280 40 230 60 160 75 100 70 65 120 40Z"/></svg>
                </div>
                <div class="hero-frame-wrap">
                    <div class="about-frame">
                        @if ($aboutImageUrl)
                            <img src="{{ $aboutImageUrl }}" alt="{{ $name }}" loading="lazy">
                        @else
                            <svg width="96" height="96" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V21H3z"/><path d="M9 21v-6h6v6"/></svg>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="biens" style="padding-top: clamp(24px, 4vw, 48px)">
        <div class="wrap">
            <div class="section-title">
                <span class="script">Nos Biens</span>
                <h2>Trouvez le bien qu'il vous faut</h2>
                <p>Location longue durée au mois ou courte durée à la journée, selon le bien.</p>
            </div>
            @if ($propertyTypes->count() > 1)
                <div class="type-filters" id="type-filters">
                    <button type="button" data-type="" aria-pressed="true">{!! $houseIcon !!}Tous les biens</button>
                    @foreach ($propertyTypes as $type)
                        <button type="button" data-type="{{ $type['type'] }}" aria-pressed="false">{!! $typeIcon($type['type']) !!}{{ $type['label'] }}</button>
                    @endforeach
                </div>
            @endif
            <div class="rooms">
                @forelse ($properties as $property)
                    <article class="room" data-type="{{ $property['type'] }}">
                        <div class="photo">
                            @if ($property['photoUrl'])
                                <img src="{{ $property['photoUrl'] }}" alt="{{ $property['name'] }}" loading="lazy">
                            @else
                                <div class="photo-fallback" data-theme="{{ $typeTheme($property['type']) }}">
                                    <span>{!! $typeIcon($property['type'], 64) !!}</span>
                                </div>
                            @endif
                            <span class="type-pill">{!! $typeIcon($property['type']) !!}{{ $property['typeLabel'] }}</span>
                        </div>
                        <div class="body">
                            <h3>{{ $property['name'] }}</h3>
                            @if ($property['city'] || $property['details'])
                                <div class="meta">{{ implode(' · ', array_filter([$property['city'], ...$property['details']])) }}</div>
                            @endif
                            @if ($showAvailability)
                                <span @class(['chip', 'full' => ! $property['free']])>{{ $property['free'] ? 'Libre aujourd\'hui' : 'Loué actuellement' }}</span>
                            @endif
                            @if ($showPrices && $property['prices'])
                                <div class="price">
                                    @foreach ($property['prices'] as $price)
                                        <strong>{{ $price }}</strong>@if (! $loop->last)<br>@endif
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="lead">Nos biens seront bientôt présentés ici. Contactez-nous pour connaître les disponibilités.</p>
                @endforelse
            </div>
        </div>
    </section>

    @php
        $serviceIconPaths = [
            'calendar' => 'M7 2h2v2h6V2h2v2h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2zM5 9v11h14V9zm2 2h2v2H7zm4 0h2v2h-2zm4 0h2v2h-2zm-8 4h2v2H7zm4 0h2v2h-2z',
            'clock' => 'M12 2a10 10 0 1 1 0 20 10 10 0 0 1 0-20zm0 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16zm1 3v5.6l3.7 2.2-1 1.7L11 13.7V7z',
            'shield' => 'M12 1.5 3.5 4.8v6.1c0 5.3 3.6 10.2 8.5 11.6 4.9-1.4 8.5-6.3 8.5-11.6V4.8zm-1.3 15-4-4 1.5-1.5 2.5 2.5 5.6-5.6 1.5 1.5z',
            'handshake' => 'M1 8.5 4.5 5l3 1.2L10.6 5c.7-.3 1.5-.2 2.1.3l5.8 5.2c.6.6.7 1.5.2 2.1-.5.6-1.4.7-2 .2l-.4-.3c.5.6.4 1.5-.2 2-.6.5-1.4.5-2-.1l-.3-.3c.4.6.3 1.4-.3 1.9-.6.5-1.4.4-1.9-.1l-.3-.3c.3.6.1 1.3-.4 1.7-.6.5-1.5.4-2-.2L4.5 13H3zM23 8.5 19.5 5l-3.3 1.3 3.5 3.1c1.2 1.1 1.4 2.9.4 4.2l.9-1.6H23zM13.3 7.6l-2.6 1.6c-.6.4-1.4.2-1.8-.4-.4-.6-.2-1.4.4-1.8L12.5 5.4z',
            'card' => 'M2 6a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2zm2 2h16V6H4zm0 4v6h16v-6zm2 2h5v2H6zm8 0h4v2h-4z',
            'wrench' => 'M21.7 18.6 13 9.9a5.5 5.5 0 0 0-7-7l3.3 3.3-2.8 2.8L3.2 5.7a5.5 5.5 0 0 0 7 7l8.7 8.7a2 2 0 0 0 2.8-2.8z',
            'key' => 'M7.5 9a5.5 5.5 0 1 1 5.2 7.3L11 18H9v2H7v2H2v-3.4l5.7-5.7A5.5 5.5 0 0 1 7.5 9zM15 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z',
            'home' => 'M12 2.5 1.5 11.6l1.3 1.5L4.5 11.7V21.5h6v-6h3v6h6v-9.8l1.7 1.4 1.3-1.5L18 8.3V4h-3v1.7z',
            'car' => 'M5 11l1.6-4.6A2 2 0 0 1 8.5 5h7a2 2 0 0 1 1.9 1.4L19 11a2 2 0 0 1 2 2v5h-2v2h-3v-2H8v2H5v-2H3v-5a2 2 0 0 1 2-2zm2.2 0h9.6l-1.1-3.5H8.3zM6.5 16a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm11 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z',
            'phone' => 'M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 0 1 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1z',
        ];
        $iconKeys = array_keys($serviceIconPaths);
        $serviceIcon = function (array $service, int $index, int $size) use ($serviceIconPaths, $iconKeys): string {
            $key = isset($serviceIconPaths[$service['icon'] ?? '']) ? $service['icon'] : $iconKeys[$index % 6];

            return '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="'.$serviceIconPaths[$key].'"/></svg>';
        };
        $serviceThemes = ['flat', 'home', 'business', 'other', 'vehicle', 'equipment'];
    @endphp
    <section id="services" class="services-section">
        <svg class="services-deco" viewBox="0 0 400 360" aria-hidden="true"><path d="M30 190 200 40l170 150M70 160v180h260V160M260 70V30h40v80M180 150h40v40h-40zm50 0h40v40h-40zm-50 50h40v40h-40zm50 0h40v40h-40z" fill="none" stroke="currentColor" stroke-width="14" stroke-linejoin="round"/></svg>
        <div class="wrap">
            <div class="services-head">
                <div class="about-kicker">{!! $houseIcon !!}<span>Services</span></div>
                <h2>Tout ce qu'il faut au <em>quotidien</em></h2>
                <p>Des services sur mesure pour une location simple, rapide et en toute confiance.</p>
            </div>
            <div class="services">
                @foreach ($services as $service)
                    <article class="service">
                        <div class="service-text">
                            <div class="icon">{!! $serviceIcon($service, $loop->index, 30) !!}</div>
                            <h3>{{ $service['title'] ?? '' }}</h3>
                            @if (filled($service['description'] ?? null))
                                <p>{{ $service['description'] }}</p>
                            @endif
                            <a class="service-arrow" href="#contact" aria-label="Nous contacter : {{ $service['title'] ?? '' }}">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </a>
                        </div>
                        <div class="service-media">
                            @if ($service['imageUrl'])
                                <img src="{{ $service['imageUrl'] }}" alt="{{ $service['title'] ?? '' }}" loading="lazy">
                            @else
                                <div class="photo-fallback" data-theme="{{ $serviceThemes[$loop->index % 6] }}">
                                    <span>{!! $serviceIcon($service, $loop->index, 56) !!}</span>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="services-cta">
                <a class="btn" href="#contact">
                    Demander un service
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16M14 6l6 6-6 6"/></svg>
                </a>
            </div>
        </div>
    </section>

    @if ($galleryUrls->isNotEmpty())
        <section id="galerie">
            <div class="wrap">
                <div class="section-head">
                    <span class="eyebrow">Galerie</span>
                    <h2>Découvrez les lieux</h2>
                </div>
                <div class="gallery">
                    @foreach ($galleryUrls as $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="Photo {{ $loop->iteration }}" loading="lazy"></a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section id="contact">
        <div class="wrap">
            <div class="contact">
                <div>
                    <span class="eyebrow" style="color: rgb(255 255 255 / .8)">Contact</span>
                    <h2>Une question, une visite, une réservation ?</h2>
                    <p class="lead">Contactez-nous : nous vous répondons rapidement.</p>
                    <div style="display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.5rem">
                        @if ($value('business_phone'))
                            <a class="btn" href="tel:{{ preg_replace('/[^\d+]/', '', $value('business_phone')) }}">Appeler</a>
                        @endif
                        @if ($whatsappUrl)
                            <a class="btn" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">WhatsApp</a>
                        @endif
                    </div>
                </div>
                <ul>
                    @if ($address)
                        <li><span><small>Adresse</small>@if ($value('site_map_url'))<a href="{{ $value('site_map_url') }}" target="_blank" rel="noopener">{{ $address }} ↗</a>@else{{ $address }}@endif</span></li>
                    @endif
                    @if ($value('business_phone'))
                        <li><span><small>Téléphone</small><a href="tel:{{ preg_replace('/[^\d+]/', '', $value('business_phone')) }}">{{ $value('business_phone') }}</a>@if ($value('business_phone_alt')) · <a href="tel:{{ preg_replace('/[^\d+]/', '', $value('business_phone_alt')) }}">{{ $value('business_phone_alt') }}</a>@endif</span></li>
                    @endif
                    @if ($value('business_email'))
                        <li><span><small>Email</small><a href="mailto:{{ $value('business_email') }}">{{ $value('business_email') }}</a></span></li>
                    @endif
                    @if ($value('site_opening_hours'))
                        <li><span><small>Horaires</small>{{ $value('site_opening_hours') }}</span></li>
                    @endif
                </ul>
            </div>
        </div>
    </section>
</main>

<footer>
    <div class="wrap">
        <div>
            © {{ now()->year }} {{ $value('business_legal_name') ?: $name }}
            @if ($value('business_tax_id'))
                · MF {{ $value('business_tax_id') }}
            @endif
        </div>
        <nav aria-label="Liens">
            @if ($value('site_facebook'))
                <a href="{{ $value('site_facebook') }}" target="_blank" rel="noopener">Facebook</a>
            @endif
            @if ($value('site_instagram'))
                <a href="{{ $value('site_instagram') }}" target="_blank" rel="noopener">Instagram</a>
            @endif
            <a href="/admin">Accès personnel</a>
        </nav>
    </div>
</footer>
<script>
    document.getElementById('type-filters')?.addEventListener('click', (event) => {
        const button = event.target.closest('button');

        if (! button) {
            return;
        }

        event.currentTarget.querySelectorAll('button').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
        document.querySelectorAll('.room').forEach((room) => {
            room.hidden = button.dataset.type !== '' && room.dataset.type !== button.dataset.type;
        });
    });
</script>
</body>
</html>
