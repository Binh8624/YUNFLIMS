{{-- CSS dùng chung cho layout khách/admin và layout nhân viên. --}}
    <style>
        :root {
            --ys-red: #c01f2e;
            --ys-bg: #f3f9f8;
            --ys-card: #fff;
            --ys-text: #0e3323;
            --ys-cream: #0e3323;
        }

        body {
            background: var(--ys-bg);
            color: var(--ys-text);
            font-family: Arial, sans-serif;
        }

        .navbar {
            background: #f3f9f8;
            border-bottom: 1px solid #b5cfc5;
        }

        .brand {
            color: var(--ys-red-soft) !important;
            font-size: 27px;
            font-weight: 900;
            letter-spacing: 1px;
        }

        .nav-link {
            color: #2b4b3d !important;
            margin: 0 7px;
        }

        .nav-link:hover {
            color: var(--ys-red-soft) !important;
        }

        .btn-red {
            background: var(--ys-red);
            color: #fff;
            border: none;
            font-weight: bold;
        }

        .btn-red:hover {
            background: #96121f;
            color: #fff;
        }

        .hero {
            min-height: 440px;
            display: flex;
            align-items: center;
            background:
                linear-gradient(90deg, #f3f9f8 0%, rgb(255 255 255 / 93%) 35%, rgb(255 255 255 / 15%) 100%),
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
            border-radius: 8px;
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
            background: #e6f1ee;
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
            color: #3f5f51;
        }

        .badge-red {
            background: var(--ys-red);
        }

        .feature-box {
            background: var(--ys-card);
            border: 1px solid #b5cfc5;
            border-radius: 8px;
            padding: 24px;
            height: 100%;
        }

        .feature-icon {
            color: var(--ys-red-soft);
            font-size: 30px;
        }

        .events-section {
            background: var(--ys-cream);
            color: #0e3323;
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
            border-top: 2px solid #7fa294;
            border-bottom: 1px solid #7fa294;
        }

        .events-heading h1 {
            margin: 0;
            color: #0e3323;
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
            color: #fff;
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
            background: #f3b73e;
            border: 3px solid #b5cfc5;
            color: #0e3323;
            text-decoration: none;
        }

        .event-card::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgb(255 255 255 / 3%), rgb(255 255 255 / 46%));
            transition: background .2s ease;
        }

        .event-card:hover::after {
            background: rgb(255 255 255 / 8%);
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
            text-shadow: 0 1px 3px rgb(30 80 90 / 33.8%);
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
            background: #e6f1ee;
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
            background: #f3f9f8;
            border-right: 1px solid #b5cfc5;
            padding: 1.25rem .75rem;
        }

        .admin-sidebar .nav-link {
            border-radius: 8px;
            margin: .15rem 0;
            padding: .65rem .8rem;
        }

        .admin-sidebar .nav-link.active,
        .admin-sidebar .nav-link:hover {
            color: #0e3323 !important;
            background: #e6f1ee;
        }

        .admin-content {
            min-width: 0;
        }

        footer {
            background: #f3f9f8;
            border-top: 1px solid #b5cfc5;
            color: #3f5f51;
        }

        footer a {
            color: #3f5f51;
            text-decoration: none;
        }

        footer a:hover {
            color: #0e3323;
        }

        @media (max-width: 767px) {
            .admin-layout {
                display: block;
            }

            .admin-sidebar {
                border-right: 0;
                border-bottom: 1px solid #b5cfc5;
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
