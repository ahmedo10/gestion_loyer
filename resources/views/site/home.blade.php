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
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap">
    <style>
        :root {
            --brand: {{ $primaryColor }};
            --brand-dark: color-mix(in oklab, var(--brand) 78%, #000);
            --brand-soft: color-mix(in oklab, var(--brand) 9%, #fff);
            --ink: #0f172a; --muted: #475569; --line: #e2e8f0; --bg: #f8fafc;
            --radius: 18px;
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
        .hero { position: relative; padding: clamp(48px, 8vw, 96px) 0 clamp(56px, 8vw, 96px); background: radial-gradient(1200px 500px at 85% -10%, var(--brand-soft), transparent 70%), linear-gradient(#fff, var(--bg)); overflow: hidden; }
        .hero .wrap { display: grid; gap: clamp(32px, 5vw, 64px); grid-template-columns: 1.05fr .95fr; align-items: center; }
        .hero h1 { font-size: clamp(2.3rem, 5.4vw, 4rem); }
        .hero h1 span { color: var(--brand); }
        .hero .lead { margin: 1.25rem 0 2rem; max-width: 34rem; }
        .hero .actions { display: flex; flex-wrap: wrap; gap: .75rem; }
        .hero-visual { position: relative; aspect-ratio: 4 / 3.4; border-radius: 28px; overflow: hidden; background: linear-gradient(135deg, var(--brand), var(--brand-dark)); box-shadow: 0 40px 80px -40px rgb(15 23 42 / .45); }
        .hero-visual img { width: 100%; height: 100%; object-fit: cover; }
        .hero-visual .placeholder { position: absolute; inset: 0; display: grid; place-items: center; color: rgb(255 255 255 / .9); }
        .hero-visual .placeholder img { width: 46%; height: auto; object-fit: contain; filter: drop-shadow(0 12px 30px rgb(0 0 0 / .25)); }
        .hero-badge { position: absolute; left: 18px; bottom: 18px; display: flex; align-items: center; gap: .6rem; padding: .7rem 1rem; border-radius: 14px; background: #fff; box-shadow: 0 12px 30px -12px rgb(15 23 42 / .35); font-weight: 600; font-size: .95rem; }
        .dot { width: 10px; height: 10px; border-radius: 50%; background: #16a34a; box-shadow: 0 0 0 4px #dcfce7; }
        .dot.full { background: #f59e0b; box-shadow: 0 0 0 4px #fef3c7; }
        @media (max-width: 860px) { .hero .wrap { grid-template-columns: 1fr; } }

        .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1px; margin-top: clamp(40px, 6vw, 64px); border-radius: var(--radius); overflow: hidden; background: var(--line); border: 1px solid var(--line); }
        .stats div { padding: 1.25rem 1.5rem; background: #fff; }
        .stats strong { display: block; font-size: 1.9rem; letter-spacing: -.02em; }
        .stats span { color: var(--muted); font-size: .9rem; }
        @media (max-width: 560px) { .stats { grid-template-columns: 1fr; } }

        /* Sections */
        .section-head { max-width: 40rem; margin-bottom: 2.5rem; }
        .section-head p { margin: .75rem 0 0; }
        .about { display: grid; gap: clamp(32px, 5vw, 72px); grid-template-columns: .9fr 1.1fr; align-items: start; }
        .about p { margin: 0 0 1rem; color: var(--muted); font-size: 1.05rem; }
        @media (max-width: 860px) { .about { grid-template-columns: 1fr; } }

        .rooms { display: grid; gap: 1.25rem; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); }
        .room { display: flex; flex-direction: column; gap: .75rem; padding: 1.5rem; border: 1px solid var(--line); border-radius: var(--radius); background: #fff; transition: box-shadow .2s, transform .2s, border-color .2s; }
        .room:hover { transform: translateY(-3px); border-color: color-mix(in oklab, var(--brand) 35%, var(--line)); box-shadow: 0 24px 48px -28px rgb(15 23 42 / .35); }
        .room { padding: 0; overflow: hidden; }
        .room .photo { aspect-ratio: 4 / 3; background: var(--brand-soft); display: grid; place-items: center; color: var(--brand); }
        .room .photo img { width: 100%; height: 100%; object-fit: cover; }
        .room .body { display: flex; flex-direction: column; gap: .6rem; padding: 1.25rem 1.5rem 1.5rem; flex: 1; }
        .type { font-size: .78rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--brand); }
        .types { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: 1.5rem; }
        .types span { padding: .35rem .8rem; border-radius: 999px; border: 1px solid var(--line); font-size: .88rem; color: var(--muted); background: #fff; }
        .room h3 { font-size: 1.2rem; }
        .room .meta { color: var(--muted); font-size: .92rem; }
        .price { margin-top: auto; padding-top: .75rem; border-top: 1px dashed var(--line); }
        .price strong { font-size: 1.35rem; color: var(--brand); }
        .price span { color: var(--muted); font-size: .9rem; }
        .chip { align-self: flex-start; padding: .2rem .65rem; border-radius: 999px; font-size: .78rem; font-weight: 600; background: #dcfce7; color: #166534; }
        .chip.full { background: #f1f5f9; color: var(--muted); }

        .services-section { background: var(--bg); }
        .services { display: grid; gap: 1.25rem; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
        .service { padding: 1.5rem; border-radius: var(--radius); background: #fff; border: 1px solid var(--line); }
        .service .icon { display: grid; place-items: center; width: 44px; height: 44px; margin-bottom: 1rem; border-radius: 12px; background: var(--brand-soft); color: var(--brand); }
        .service h3 { font-size: 1.1rem; margin-bottom: .35rem; }
        .service p { margin: 0; color: var(--muted); font-size: .95rem; }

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
    $icon = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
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
    <section class="hero">
        <div class="wrap">
            <div>
                @if ($value('site_tagline'))
                    <span class="eyebrow">{{ $value('site_tagline') }}</span>
                @endif
                <h1>{{ $value('site_hero_title') }}</h1>
                @if ($value('site_hero_text'))
                    <p class="lead">{{ $value('site_hero_text') }}</p>
                @endif
                <div class="actions">
                    <a class="btn btn-primary" href="#contact">Demander une visite</a>
                    <a class="btn btn-ghost" href="#biens">Voir les biens</a>
                </div>
            </div>
            <div class="hero-visual">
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
                @if ($showAvailability)
                    <div class="hero-badge">
                        <span @class(['dot', 'full' => $stats['free'] === 0])></span>
                        {{ $stats['free'] > 0 ? $stats['free'].' bien(s) libre(s) aujourd\'hui' : 'Tout est loué — contactez-nous pour les prochaines disponibilités' }}
                    </div>
                @endif
            </div>
        </div>
        <div class="wrap">
            <div class="stats">
                <div><strong>{{ $stats['properties'] }}</strong><span>biens proposés</span></div>
                <div><strong>{{ $stats['types'] }}</strong><span>catégories de biens</span></div>
                <div><strong>{{ count($services) }}</strong><span>services proposés</span></div>
            </div>
        </div>
    </section>

    <section id="apropos">
        <div class="wrap about">
            <div>
                <span class="eyebrow">À propos</span>
                <h2>Des biens entretenus, une location simple</h2>
            </div>
            <div>
                @forelse ($about as $paragraph)
                    <p>{{ $paragraph }}</p>
                @empty
                    <p>{{ $name }} propose à la location des maisons, appartements, locaux professionnels et biens mobiliers, au mois ou à la journée, avec un interlocuteur unique du contrat jusqu'à la restitution.</p>
                @endforelse
                @if ($address)
                    <p><strong>{{ $address }}</strong></p>
                @endif
            </div>
        </div>
    </section>

    <section id="biens" style="padding-top: 0">
        <div class="wrap">
            <div class="section-head">
                <span class="eyebrow">Nos biens</span>
                <h2>Trouvez le bien qu'il vous faut</h2>
                <p class="lead">Location longue durée au mois ou courte durée à la journée, selon le bien.</p>
            </div>
            @if ($propertyTypes->count() > 1)
                <div class="types">
                    @foreach ($propertyTypes as $type)
                        <span>{{ $type['label'] }} · {{ $type['count'] }}@if ($showAvailability) ({{ $type['free'] }} libre(s))@endif</span>
                    @endforeach
                </div>
            @endif
            <div class="rooms">
                @forelse ($properties as $property)
                    <article class="room">
                        <div class="photo">
                            @if ($property['photoUrl'])
                                <img src="{{ $property['photoUrl'] }}" alt="{{ $property['name'] }}" loading="lazy">
                            @else
                                <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V21H3z"/><path d="M9 21v-6h6v6"/></svg>
                            @endif
                        </div>
                        <div class="body">
                            <span class="type">{{ $property['typeLabel'] }}</span>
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

    <section id="services" class="services-section">
        <div class="wrap">
            <div class="section-head">
                <span class="eyebrow">Services</span>
                <h2>Tout ce qu'il faut au quotidien</h2>
            </div>
            <div class="services">
                @foreach ($services as $service)
                    <article class="service">
                        <div class="icon">{!! $icon !!}</div>
                        <h3>{{ $service['title'] ?? '' }}</h3>
                        @if (filled($service['description'] ?? null))
                            <p>{{ $service['description'] }}</p>
                        @endif
                    </article>
                @endforeach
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
</body>
</html>
