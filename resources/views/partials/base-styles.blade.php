{{-- CSS dùng chung cho layout khách/admin và layout nhân viên. --}}
    <style>
        :root {
            --ys-red: #8a1f2b;
            --ys-bg: #0e161b;
            --ys-card: #1a262c;
            --ys-text: #f2f4f2;
            --ys-cream: #f5f6f5;
        }

        body {
            background: var(--ys-bg);
            color: var(--ys-text);
            font-family: Arial, sans-serif;
        }

        .navbar {
            background: #080d0f;
            border-bottom: 1px solid #27363e;
        }

        .brand {
            color: var(--ys-red-soft) !important;
            font-size: 27px;
            font-weight: 900;
            letter-spacing: 1px;
        }

        .nav-link {
            color: #dbe0e0 !important;
            margin: 0 7px;
        }

        .nav-link:hover {
            color: var(--ys-red-soft) !important;
        }

        .btn-red {
            background: var(--ys-red);
            color: white;
            border: none;
            font-weight: bold;
        }

        .btn-red:hover {
            background: #6b1520;
            color: white;
        }

        .hero {
            min-height: 440px;
            display: flex;
            align-items: center;
            background:
                linear-gradient(90deg, #0e161b 0%, rgb(14 22 27 / .93) 35%, rgb(14 22 27 / .15) 100%),
                url('https://image.tmdb.org/t/p/w1280/8b8R8l88Qje9dn9OE8PY05Nxl1X.jpg')
                center 30% / cover no-repeat;
        }

        .hero-content {
            max-width: 600px;
            padding-top: 65px;
            padding-bottom: 65px;
        }

        .section-title {
            font-size: 27px;
            font-weight: 800;
            border-left: 5px solid var(--ys-thread);
            padding-left: 12px;
        }

        .movie-card {
            height: 100%;
            background: var(--ys-card);
            border-radius: 2px;
            overflow: hidden;
            transition: transform .25s ease;
        }

        .movie-card:hover {
            transform: translateY(-6px);
        }

        .movie-poster {
            width: 100%;
            aspect-ratio: 2 / 3;
            object-fit: cover;
            display: block;
            background: #27363e;
        }

        .movie-info {
            padding: 15px;
        }

        .movie-title {
            font-size: 17px;
            font-weight: 700;
            min-height: 42px;
        }

        .movie-meta {
            font-size: 13px;
            color: #b0bcc0;
        }

        .badge-red {
            background: var(--ys-red);
        }

        .feature-box {
            background: var(--ys-card);
            border: 1px solid #2f4048;
            border-radius: 2px;
            padding: 24px;
            height: 100%;
        }

        .feature-icon {
            color: var(--ys-red-soft);
            font-size: 30px;
        }

        .events-section {
            background: var(--ys-cream);
            color: #1f2c33;
            padding: 2.75rem 0 3rem;
        }

        .events-heading {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.35rem;
        }

        .events-heading::before,
        .events-heading::after {
            content: '';
            height: 7px;
            flex: 1;
            border-top: 2px solid #778990;
            border-bottom: 1px solid #778990;
        }

        .events-heading h1 {
            margin: 0;
            color: #1e2b31;
            font-size: clamp(2rem, 4vw, 3.2rem);
            font-weight: 900;
            letter-spacing: .12em;
            line-height: 1;
        }

        .events-tabs {
            display: flex;
            justify-content: center;
            margin-bottom: 1rem;
        }

        .events-tab {
            position: relative;
            padding: .65rem 2.5rem;
            color: white;
            background: var(--ys-red);
            font-size: .95rem;
            font-weight: 700;
            text-decoration: none;
            clip-path: polygon(0 0, 100% 0, 93% 50%, 100% 100%, 0 100%, 7% 50%);
        }

        .events-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .45rem;
        }

        .event-card {
            position: relative;
            display: block;
            min-height: 170px;
            overflow: hidden;
            background: #d7d1b9;
            border: 3px solid #222f36;
            color: white;
            text-decoration: none;
        }

        .event-card::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgb(0 0 0 / .03), rgb(0 0 0 / .46));
            transition: background .2s ease;
        }

        .event-card:hover::after {
            background: rgb(0 0 0 / .08);
        }

        .event-card img {
            width: 100%;
            height: 100%;
            min-height: 170px;
            display: block;
            object-fit: cover;
            transition: transform .3s ease;
        }

        .event-card:hover img {
            transform: scale(1.04);
        }

        .event-card span {
            position: absolute;
            z-index: 1;
            right: .75rem;
            bottom: .65rem;
            left: .75rem;
            font-size: .95rem;
            font-weight: 800;
            text-shadow: 0 1px 3px rgb(0 0 0 / .75);
        }

        .events-grid--featured {
            grid-template-columns: 1fr 1.8fr 1fr;
            margin-top: 3.25rem;
        }

        .events-grid--featured .event-card {
            min-height: 275px;
        }

        .events-grid--featured .event-card img {
            min-height: 275px;
        }

        .events-divider {
            height: 2px;
            margin-top: 1.25rem;
            background: #2d3d45;
        }

        @media (max-width: 767px) {
            .events-section {
                padding: 2rem 0;
            }

            .events-heading {
                gap: .55rem;
            }

            .events-heading h1 {
                font-size: 1.85rem;
            }

            .events-grid,
            .events-grid--featured {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                margin-top: 1.5rem;
            }

            .events-grid .event-card,
            .events-grid .event-card img,
            .events-grid--featured .event-card,
            .events-grid--featured .event-card img {
                min-height: 135px;
            }

            .events-grid--featured .event-card:nth-child(2) {
                grid-column: span 2;
            }
        }

        .admin-layout {
            display: grid;
            grid-template-columns: 230px minmax(0, 1fr);
            min-height: calc(100vh - 180px);
        }

        .admin-sidebar {
            background: #0a1014;
            border-right: 1px solid #27363e;
            padding: 1.25rem .75rem;
        }

        .admin-sidebar .nav-link {
            border-radius: 2px;
            margin: .15rem 0;
            padding: .65rem .8rem;
        }

        .admin-sidebar .nav-link.active,
        .admin-sidebar .nav-link:hover {
            color: #fff !important;
            background: #27363e;
        }

        .admin-content {
            min-width: 0;
        }

        footer {
            background: #080d0f;
            border-top: 1px solid #27363e;
            color: #b0bcc0;
        }

        footer a {
            color: #b0bcc0;
            text-decoration: none;
        }

        footer a:hover {
            color: white;
        }

        @media (max-width: 767px) {
            .admin-layout {
                display: block;
            }

            .admin-sidebar {
                border-right: 0;
                border-bottom: 1px solid #27363e;
                padding: .5rem;
            }

            .admin-sidebar .nav {
                flex-direction: row !important;
                overflow-x: auto;
                flex-wrap: nowrap;
            }

            .admin-sidebar .nav-link {
                white-space: nowrap;
            }

            .hero {
                min-height: 360px;
                background-position: center;
            }

            .hero-content {
                padding-top: 45px;
                padding-bottom: 45px;
            }

            .hero h1 {
                font-size: 32px;
            }

            .section-title {
                font-size: 22px;
            }
        }
    </style>
