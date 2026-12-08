{{-- Couleurs du panneau d'administration, injectées sans compilation (hook HEAD_END). --}}
<style>
    :root {
        --sb-from: #1e1b4b;
        --sb-to: #1e3a8a;
        --sb-text: rgb(255 255 255 / .82);
        --sb-muted: #a5b4fc;
        --sb-icon: #93c5fd;
        --sb-accent: #fbbf24;
    }

    /* Barre latérale : dégradé indigo → bleu */
    .fi-main-sidebar,
    .fi-main-sidebar .fi-sidebar-header,
    .fi-main-sidebar .fi-sidebar-nav,
    .fi-main-sidebar .fi-sidebar-footer {
        background: transparent;
        border-color: rgb(255 255 255 / .08);
    }
    .fi-main-sidebar {
        background: linear-gradient(180deg, var(--sb-from) 0%, var(--sb-to) 100%);
        box-shadow: 4px 0 24px -12px rgb(30 27 75 / .6);
    }
    .fi-main-sidebar .fi-sidebar-header {
        box-shadow: none;
        border-bottom: 1px solid rgb(255 255 255 / .08);
    }
    .fi-main-sidebar .fi-logo,
    .fi-main-sidebar .fi-sidebar-header-logo-ctn {
        color: #fff;
    }
    .fi-main-sidebar .fi-sidebar-header .fi-icon-btn {
        color: var(--sb-muted);
    }

    /* Titres de groupes */
    .fi-main-sidebar .fi-sidebar-group-label {
        color: var(--sb-muted);
        text-transform: uppercase;
        letter-spacing: .08em;
        font-size: .7rem;
    }
    .fi-main-sidebar .fi-sidebar-group-btn .fi-icon,
    .fi-main-sidebar .fi-sidebar-group-collapse-btn {
        color: var(--sb-muted);
    }

    /* Liens */
    .fi-main-sidebar .fi-sidebar-item-btn {
        position: relative;
        border-radius: .625rem;
        transition: background-color .15s, color .15s;
    }
    .fi-main-sidebar .fi-sidebar-item-label {
        color: var(--sb-text);
    }
    .fi-main-sidebar .fi-sidebar-item-icon {
        color: var(--sb-icon);
    }
    .fi-main-sidebar .fi-sidebar-item-btn:hover,
    .fi-main-sidebar .fi-sidebar-item-btn:focus-visible {
        background: rgb(255 255 255 / .1);
    }
    .fi-main-sidebar .fi-sidebar-item-btn:hover .fi-sidebar-item-label {
        color: #fff;
    }

    /* Page active : fond clair et liseré doré */
    .fi-main-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: rgb(255 255 255 / .16);
        box-shadow: inset 3px 0 0 var(--sb-accent);
    }
    .fi-main-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label {
        color: #fff;
        font-weight: 600;
    }
    .fi-main-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon {
        color: var(--sb-accent);
    }
    .fi-main-sidebar .fi-sidebar-item-grouped-border-part,
    .fi-main-sidebar .fi-sidebar-item-grouped-border-part-not-first,
    .fi-main-sidebar .fi-sidebar-item-grouped-border-part-not-last {
        background: rgb(255 255 255 / .2);
    }

    /* Barre du haut : fin liseré dégradé */
    .fi-topbar {
        border-bottom: 0;
        background-image: linear-gradient(90deg, #6366f1, #3b82f6 45%, #fbbf24);
        background-size: 100% 3px;
        background-repeat: no-repeat;
        background-position: bottom;
    }

    /* Tableau de bord : une couleur par chiffre clé */
    .lc-stat-emerald { --c1: #059669; --c2: #10b981; }
    .lc-stat-indigo { --c1: #4338ca; --c2: #6366f1; }
    .lc-stat-rose { --c1: #be123c; --c2: #f43f5e; }
    .lc-stat-amber { --c1: #d97706; --c2: #f59e0b; }
    .lc-stat-blue { --c1: #1d4ed8; --c2: #3b82f6; }
    .lc-stat-teal { --c1: #0f766e; --c2: #14b8a6; }
    .lc-stat-violet { --c1: #6d28d9; --c2: #8b5cf6; }
    .lc-stat-sky { --c1: #0369a1; --c2: #0ea5e9; }
    .lc-stat-orange { --c1: #c2410c; --c2: #f97316; }

    .fi-wi-stats-overview-stat.lc-stat {
        position: relative;
        overflow: hidden;
        border: 0;
        background: linear-gradient(135deg, var(--c1), var(--c2));
        box-shadow: 0 12px 28px -14px var(--c1);
        transition: transform .15s, box-shadow .15s;
    }
    .fi-wi-stats-overview-stat.lc-stat::after {
        content: '';
        position: absolute;
        right: -2.5rem;
        top: -2.5rem;
        width: 8rem;
        height: 8rem;
        border-radius: 999px;
        background: rgb(255 255 255 / .12);
        pointer-events: none;
    }
    a.fi-wi-stats-overview-stat.lc-stat:hover {
        transform: translateY(-2px);
        box-shadow: 0 18px 32px -14px var(--c1);
    }
    .lc-stat .fi-wi-stats-overview-stat-label,
    .lc-stat .fi-wi-stats-overview-stat-description,
    .lc-stat .fi-wi-stats-overview-stat-description .fi-icon {
        color: rgb(255 255 255 / .85);
    }
    .lc-stat .fi-wi-stats-overview-stat-value {
        color: #fff;
    }
    .lc-stat .fi-wi-stats-overview-stat-label-ctn > .fi-icon {
        color: #fff;
        padding: .3rem;
        width: 1.9rem;
        height: 1.9rem;
        border-radius: .6rem;
        background: rgb(255 255 255 / .2);
    }

    /* Graphiques et tableaux : liseré coloré en tête */
    .fi-wi-chart .fi-section {
        box-shadow: inset 0 4px 0 #6366f1, 0 1px 3px rgb(15 23 42 / .08);
    }
    .fi-wi-table .fi-ta-ctn {
        box-shadow: inset 0 4px 0 #14b8a6, 0 1px 3px rgb(15 23 42 / .08);
    }

    /* Fond des pages légèrement teinté */
    .fi-body:not(.dark *) {
        background: #f5f7ff;
    }
</style>
