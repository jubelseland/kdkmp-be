<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Koperasi Desa Merah Putih</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,600&display=swap" rel="stylesheet" />


    <style>
        html,
        body {
            overflow-x: hidden;
        }

        body {
            font-family: Figtree, sans-serif;
            background: #f3f4f6;
            margin: 0;
        }

        /* Navbar Styles */
        .navbar {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar-title {
            color: white;
            font-size: 1.5rem;
            font-weight: bold;
        }

        .navbar-actions {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .btn-nav {
            padding: 0.5rem 1.5rem;
            border-radius: 0.5rem;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .btn-login {
            background: white;
            color: #b91c1c;
            border-color: white;
        }

        .btn-login:hover {
            background: transparent;
            color: white;
            border-color: white;
        }

        .btn-register {
            background: transparent;
            color: white;
            border-color: white;
        }

        .btn-register:hover {
            background: white;
            color: #b91c1c;
        }

        .hamburger-menu {
            display: none;
            flex-direction: column;
            background: none;
            border: none;
            cursor: pointer;
            padding: 0.5rem;
        }

        .hamburger-line {
            width: 25px;
            height: 3px;
            background: white;
            margin: 3px 0;
            transition: 0.3s;
        }

        .hamburger-menu.active .hamburger-line:nth-child(1) {
            transform: rotate(-45deg) translate(-5px, 6px);
        }

        .hamburger-menu.active .hamburger-line:nth-child(2) {
            opacity: 0;
        }

        .hamburger-menu.active .hamburger-line:nth-child(3) {
            transform: rotate(45deg) translate(-5px, -6px);
        }

        /* Mobile Menu */
        .mobile-menu {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            z-index: 2000;
            justify-content: center;
            align-items: center;
        }

        .mobile-menu-content {
            background: white;
            padding: 2rem;
            border-radius: 1rem;
            text-align: center;
            max-width: 300px;
            width: 90%;
            position: relative;
        }

        .mobile-menu-close {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6b7280;
        }

        .mobile-menu-actions {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .mobile-btn {
            padding: 0.75rem 1.5rem;
            border-radius: 0.5rem;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .mobile-btn-login {
            background: #b91c1c;
            color: white;
            border-color: #b91c1c;
        }

        .mobile-btn-login:hover {
            background: transparent;
            color: #b91c1c;
            border-color: #b91c1c;
        }

        .mobile-btn-register {
            background: transparent;
            color: #b91c1c;
            border-color: #b91c1c;
        }

        .mobile-btn-register:hover {
            background: #b91c1c;
            color: white;
        }

        @media (max-width: 768px) {
            .navbar-actions {
                display: none;
            }

            .hamburger-menu {
                display: flex;
            }

            .navbar {
                padding: 1rem;
            }

            .navbar-title {
                font-size: 1.2rem;
            }
        }

        .container {
            max-width: 1100px;
            margin: 0 auto;
            padding: 2rem;
            box-sizing: border-box;
        }

        .banner-card {
            background: #fff;
            border-radius: 1rem;
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.1);
            overflow: hidden;
            margin-bottom: 2rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 0;
            max-width: 100%;
            box-sizing: border-box;
        }

        .banner-img {
            width: 100%;
            max-width: 900px;
            margin: 0 auto;
            border-radius: 1rem 1rem 0 0;
            overflow: hidden;
            background: none;
            box-shadow: none;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            box-sizing: border-box;
        }

        .banner-img img {
            width: 100%;
            height: auto;
            display: block;
            object-fit: contain;
        }

        .banner-content {
            width: 100%;
            max-width: 900px;
            margin: 0 auto;
            padding: 2.5rem 2rem 2rem 2rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            justify-content: center;
            box-sizing: border-box;
        }

        .banner-title {
            font-size: 2.5rem;
            font-weight: bold;
            color: #b91c1c;
            margin-bottom: 1rem;
        }

        .banner-desc {
            font-size: 1.2rem;
            color: #374151;
        }

        .section-title {
            font-size: 2rem;
            font-weight: 600;
            color: #b91c1c;
            margin: 2rem 0 1rem;
        }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.5rem;
            max-width: 100%;
            box-sizing: border-box;
        }

        .feature-card {
            background: #fff;
            border-radius: 1rem;
            box-shadow: 0 4px 16px 0 rgba(31, 38, 135, 0.07);
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            box-sizing: border-box;
        }

        .feature-icon {
            font-size: 2rem;
            color: #ef4444;
            margin-bottom: 0.5rem;
        }

        .feature-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #b91c1c;
            margin-bottom: 0.25rem;
        }

        .feature-desc {
            font-size: 0.95rem;
            color: #374151;
        }

        /* Style baru untuk feature-grid seperti gambar */
        .features-grid-new {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 2rem;
            max-width: 100%;
            box-sizing: border-box;
        }

        .feature-card-new {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .feature-container {
            width: 120px;
            height: 120px;
            border-radius: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
            box-shadow: 0 4px 16px 0 rgba(31, 38, 135, 0.1);
        }

        .feature-icon-new {
            font-size: 3rem;
        }

        .feature-title-new {
            font-size: 1rem;
            font-weight: 600;
            color: #000;
            margin-bottom: 0.25rem;
            line-height: 1.2;
        }

        .feature-desc-new {
            font-size: 0.9rem;
            color: #6b7280;
            line-height: 1.3;
        }

        /* Warna untuk setiap feature */
        .feature-haji {
            background: #dcfce7;
        }

        .feature-kurban {
            background: #fef3c7;
        }

        .feature-pinjaman {
            background: #dbeafe;
        }

        .feature-simpanan {
            background: #fef3c7;
        }

        .feature-apotek {
            background: #fce7f3;
        }

        .feature-klinik {
            background: #fce7f3;
        }

        .feature-kantor {
            background: #fef3c7;
        }

        .feature-sembako {
            background: #dcfce7;
        }

        .feature-gudang {
            background: #e9d5ff;
        }

        .feature-logistik {
            background: #ccfbf1;
        }

        .feature-shu {
            background: #dbeafe;
        }

        /* Modal styles */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }

        .modal {
            background: white;
            border-radius: 1rem;
            padding: 2rem;
            max-width: 500px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            position: relative;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e5e7eb;
        }

        .modal-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #b91c1c;
            margin: 0;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6b7280;
            padding: 0.5rem;
            border-radius: 0.5rem;
            transition: background 0.2s;
        }

        .modal-close:hover {
            background: #f3f4f6;
        }

        .modal-content {
            color: #374151;
            line-height: 1.6;
        }

        .modal-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
            text-align: center;
        }

        .feature-card-new {
            cursor: pointer;
            transition: transform 0.2s;
        }

        .feature-card-new:hover {
            transform: translateY(-2px);
        }

        /* Footer styles */
        .footer {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            margin-top: 4rem;
            border-radius: 2rem 2rem 0 0;
            padding: 3rem 2rem 1rem 2rem;
            position: relative;
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 3rem;
        }

        .footer-brand {
            color: white;
        }

        .footer-logo {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .footer-logo-icon {
            width: 40px;
            height: 40px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: bold;
            color: white;
        }

        .footer-logo-text {
            font-size: 1.5rem;
            font-weight: bold;
            color: white;
        }

        .footer-desc {
            color: rgba(255, 255, 255, 0.9);
            margin-bottom: 1.5rem;
            line-height: 1.6;
        }

        .newsletter-section h4 {
            color: white;
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .newsletter-form {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
        }

        .newsletter-input {
            flex: 1;
            padding: 0.75rem 1rem;
            border: none;
            border-radius: 0.5rem;
            background: rgba(255, 255, 255, 0.1);
            color: white;
            font-size: 0.9rem;
        }

        .newsletter-input::placeholder {
            color: rgba(255, 255, 255, 0.7);
        }

        .newsletter-btn {
            padding: 0.75rem 1.5rem;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 0.5rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .newsletter-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-1px);
        }

        .footer-section h4 {
            color: white;
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .footer-links {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .footer-links li {
            margin-bottom: 0.5rem;
        }

        .footer-links a {
            color: rgba(255, 255, 255, 0.9);
            text-decoration: none;
            transition: color 0.2s;
        }

        .footer-links a:hover {
            color: white;
        }

        .new-tag {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 0.25rem;
            font-size: 0.7rem;
            margin-left: 0.5rem;
        }

        .app-download-btn {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            background: rgba(255, 255, 255, 0.1);
            color: white;
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            text-decoration: none;
            margin-bottom: 0.75rem;
            transition: background 0.2s;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .app-download-btn:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .app-download-btn .app-icon {
            font-size: 1.5rem;
        }

        .app-download-btn .app-text {
            display: flex;
            flex-direction: column;
        }

        .app-download-btn .app-text small {
            font-size: 0.7rem;
            color: rgba(255, 255, 255, 0.7);
        }

        .app-download-btn .app-text span {
            font-size: 0.9rem;
            font-weight: 600;
        }

        .footer-bottom {
            background: rgba(0, 0, 0, 0.2);
            margin: 2rem -2rem -1rem -2rem;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 0 0 2rem 2rem;
        }

        .footer-copyright {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.9rem;
        }

        .footer-social {
            display: flex;
            gap: 1rem;
        }

        .social-icon {
            width: 40px;
            height: 40px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-decoration: none;
            transition: background 0.2s;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .social-icon:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .buy-now-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 0.75rem 2rem;
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 0.5rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .buy-now-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-1px);
        }

        @media (max-width: 1100px) {
            .container {
                padding: 1rem;
            }

            .navbar {
                padding: 0.75rem 1rem;
            }

            .banner-img,
            .banner-content {
                max-width: 100%;
            }
        }

        @media (max-width: 900px) {
            .banner-title {
                font-size: 2rem;
            }

            .banner-content {
                padding: 2rem 1rem 1.5rem 1rem;
            }

            .section-title {
                font-size: 1.5rem;
            }

            .features-grid {
                grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
                gap: 1rem;
            }

            .feature-card {
                padding: 1rem;
            }

            .features-grid-new {
                grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
                gap: 1.5rem;
            }

            .feature-container {
                width: 100px;
                height: 100px;
            }

            .feature-icon-new {
                font-size: 2.5rem;
            }

            .footer-content {
                grid-template-columns: 1fr 1fr;
                gap: 2rem;
            }

            .footer-brand {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 600px) {
            .container {
                padding: 0.5rem;
            }

            .banner-card {
                border-radius: 0.7rem;
            }

            .banner-img {
                border-radius: 0.7rem 0.7rem 0 0;
            }

            .banner-title {
                font-size: 1.2rem;
            }

            .banner-content {
                padding: 1rem 0.5rem 1rem 0.5rem;
            }

            .section-title {
                font-size: 1.1rem;
            }

            .features-grid {
                grid-template-columns: 1fr;
                gap: 0.7rem;
            }

            .feature-card {
                padding: 0.7rem;
            }

            .features-grid-new {
                grid-template-columns: repeat(3, 1fr);
                gap: 1rem;
            }

            .feature-container {
                width: 80px;
                height: 80px;
                border-radius: 1rem;
            }

            .feature-icon-new {
                font-size: 2rem;
            }

            .feature-title-new {
                font-size: 0.9rem;
            }

            .feature-desc-new {
                font-size: 0.8rem;
            }

            .info-card {
                padding: 0.7rem;
            }

            .info-list li {
                font-size: 1rem;
            }

            .footer {
                padding: 2rem 1rem 1rem 1rem;
                border-radius: 1rem 1rem 0 0;
            }

            .footer-content {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .newsletter-form {
                flex-direction: column;
            }

            .footer-bottom {
                margin: 1.5rem -1rem -1rem -1rem;
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
        }
    </style>
</head>

<body>
    <!-- Navbar -->
    <div class="navbar">
        <div class="navbar-title">Koperasi Desa Merah Putih</div>
        <div class="navbar-actions">
            @if (Route::has('login'))
            @auth
            <a href="{{ url('/admin') }}" class="btn-nav btn-login">Dashboard</a>
            @else
            <a href="{{ url('/admin') }}" class="btn-nav btn-login">Login</a>
            @if (Route::has('register'))
            <a href="#" class="btn-nav btn-register">Register</a>
            @endif
            @endauth
            @endif
        </div>
        <button class="hamburger-menu" onclick="toggleMobileMenu()">
            <div class="hamburger-line"></div>
            <div class="hamburger-line"></div>
            <div class="hamburger-line"></div>
        </button>
    </div>
    <!-- Mobile Menu Overlay -->
    <div class="mobile-menu" id="mobileMenu">
        <button class="mobile-menu-close" onclick="toggleMobileMenu()">&times;</button>
        <div class="mobile-menu-content">
            <h3 style="color: #b91c1c; margin-bottom: 1.5rem; font-size: 1.3rem;">Koperasi Desa Merah Putih</h3>
            <div class="mobile-menu-actions">
                @if (Route::has('login'))
                @auth
                <a href="{{ url('/dashboard') }}" class="mobile-btn mobile-btn-login">Dashboard</a>
                @else
                <a href="http://127.0.0.1:8000/admin/login" class="mobile-btn mobile-btn-login">Login</a>
                @if (Route::has('register'))
                <a href="{{ route('register') }}" class="mobile-btn mobile-btn-register">Register</a>
                @endif
                @endauth
                @endif
            </div>
        </div>
    </div>

    <div class="container">
        <!-- Banner Card -->
        <div class="banner-card" style="flex-direction:column; align-items:center; padding:0; min-height:unset;">
            <div class="banner-img" style="width:100%; max-width:900px; margin:0 auto; border-radius:1rem 1rem 0 0; overflow:hidden; background:none; box-shadow:none; display:flex; align-items:center; justify-content:center; padding:0;">
                <img src="/assets/images/banner-landing.png" alt="Banner Koperasi" style="width:100%;height:auto;display:block;object-fit:contain;">
            </div>
            <div class="banner-content" style="width:100%; max-width:900px; margin:0 auto; padding:2.5rem 2rem 2rem 2rem; display:flex; flex-direction:column; align-items:center; text-align:center; justify-content:center;">
                <div class="banner-title">Koperasi Desa Merah Putih</div>
                <div class="banner-desc">
                    Selamat datang di website Koperasi Desa Merah Putih. Kami hadir untuk melayani kebutuhan anggota dan masyarakat desa melalui berbagai layanan simpan pinjam, marketplace, dan fitur digital lainnya.
                </div>
            </div>
        </div>

        <!-- Fitur Utama -->
        <h1 class="section-title" style="text-align:center;">Fitur Utama Koperasi</h1>
        <div class="features-grid-new">
            <div class="feature-card-new" onclick="openModal('simpanan')">
                <div class="feature-container feature-simpanan">
                    <div class="feature-icon-new">🏦</div>
                </div>
                <div class="feature-title-new">Simpanan</div>
            </div>
            <div class="feature-card-new" onclick="openModal('pinjaman')">
                <div class="feature-container feature-pinjaman">
                    <div class="feature-icon-new">💳</div>
                </div>
                <div class="feature-title-new">Pinjaman</div>
            </div>
            <div class="feature-card-new" onclick="openModal('haji')">
                <div class="feature-container feature-haji">
                    <div class="feature-icon-new">🕋</div>
                </div>
                <div class="feature-title-new">Tabungan<br>Haji/Umroh</div>
            </div>
            <div class="feature-card-new" onclick="openModal('kurban')">
                <div class="feature-container feature-kurban">
                    <div class="feature-icon-new">🐄</div>
                </div>
                <div class="feature-title-new">Tabungan<br>Kurban</div>
            </div>
            <div class="feature-card-new" onclick="openModal('apotek')">
                <div class="feature-container feature-apotek">
                    <div class="feature-icon-new">⚕️</div>
                </div>
                <div class="feature-title-new">Apotek</div>
            </div>
            <div class="feature-card-new" onclick="openModal('klinik')">
                <div class="feature-container feature-klinik">
                    <div class="feature-icon-new">🏥</div>
                </div>
                <div class="feature-title-new">Klinik</div>
            </div>
            <div class="feature-card-new" onclick="openModal('kantor')">
                <div class="feature-container feature-kantor">
                    <div class="feature-icon-new">🏢</div>
                </div>
                <div class="feature-title-new">Kantor<br>Koperasi</div>
            </div>
            <div class="feature-card-new" onclick="openModal('sembako')">
                <div class="feature-container feature-sembako">
                    <div class="feature-icon-new">🛒</div>
                </div>
                <div class="feature-title-new">Sembako</div>
            </div>
            <div class="feature-card-new" onclick="openModal('gudang')">
                <div class="feature-container feature-gudang">
                    <div class="feature-icon-new">🏭</div>
                </div>
                <div class="feature-title-new">Gudang</div>
            </div>
            <div class="feature-card-new" onclick="openModal('logistik')">
                <div class="feature-container feature-logistik">
                    <div class="feature-icon-new">🚚</div>
                </div>
                <div class="feature-title-new">Logistik</div>
            </div>
            <div class="feature-card-new" onclick="openModal('shu')">
                <div class="feature-container feature-shu">
                    <div class="feature-icon-new">💰</div>
                </div>
                <div class="feature-title-new">SHU</div>
            </div>
        </div>

        <!-- Informasi Wilayah -->
        <!-- <div class="section-title">Wilayah Layanan Koperasi</div>
            <div class="info-card">
                <ul class="info-list">
                    <li><strong>Kota:</strong> Kabupaten Tangerang</li>
                    <li><strong>Kecamatan:</strong> Sukadiri</li>
                    <li><strong>Desa:</strong> Kosambi</li>
                </ul>
            </div> -->

        <!-- Footer -->
        <div class="footer">
            <div class="footer-content">
                <!-- Brand/About Section -->
                <div class="footer-brand">
                    <div class="footer-logo">
                        <div class="footer-logo-text">Koperasi Desa Merah Putih</div>
                    </div>
                    <div class="footer-desc">
                        Koperasi Desa Merah Putih hadir untuk melayani kebutuhan anggota dan masyarakat desa melalui berbagai layanan simpan pinjam, marketplace, dan fitur digital lainnya.
                    </div>
                    <div class="newsletter-section">
                        <h4>Diskusi lebih lanjut</h4>
                        <div class="newsletter-form">
                            <input type="email" class="newsletter-input" placeholder="Email Anda">
                            <button class="newsletter-btn">Submit</button>
                        </div>
                    </div>
                </div>

                <!-- Layanan Section -->
                <div class="footer-section">
                    <h4>Layanan</h4>
                    <ul class="footer-links">
                        <li><a href="#">Simpanan</a></li>
                        <li><a href="#">Pinjaman</a></li>
                        <li><a href="#">Tabungan Haji</a></li>
                        <li><a href="#">Tabungan Umroh</a></li>
                        <li><a href="#">Tabungan Kurban</a></li>
                    </ul>
                </div>

                <!-- Marketplace Section -->
                <div class="footer-section">
                    <h4>Marketplace</h4>
                    <ul class="footer-links">
                        <li><a href="#">Sembako</a></li>
                        <li><a href="#">Apotek</a></li>
                        <li><a href="#">Klinik</a></li>
                        <li><a href="#">Logistik <span class="new-tag">Baru</span></a></li>
                        <li><a href="#">Gudang</a></li>
                    </ul>
                </div>

                <!-- App Download Section -->
                <div class="footer-section">
                    <h4>Download Aplikasi</h4>
                    <a href="#" class="app-download-btn">
                        <div class="app-icon">🍎</div>
                        <div class="app-text">
                            <small>Download di</small>
                            <span>App Store</span>
                        </div>
                    </a>
                    <a href="#" class="app-download-btn">
                        <div class="app-icon">🤖</div>
                        <div class="app-text">
                            <small>Download di</small>
                            <span>Google Play</span>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Footer Bottom -->
            <div class="footer-bottom">
                <div class="footer-copyright">
                    © 2025 Koperasi Desa Merah Putih, Dibuat dengan ❤️ untuk masyarakat yang lebih baik.
                </div>
                <div class="footer-social">
                    <a href="#" class="social-icon">📘</a>
                    <a href="#" class="social-icon">📱</a>
                    <a href="#" class="social-icon">🐦</a>
                    <a href="#" class="social-icon">📷</a>
                </div>
                <button class="buy-now-btn">Gabung Sekarang</button>
            </div>
        </div>
    </div>

    <!-- Modal Overlay -->
    <div class="modal-overlay" id="modalOverlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle"></h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-content">
                <div class="modal-icon" id="modalIcon"></div>
                <div id="modalContent"></div>
            </div>
        </div>
    </div>

    <script>
        // Data untuk setiap fitur
        const featureData = {
            simpanan: {
                title: "Simpanan",
                icon: "🏦",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Layanan Simpanan Anggota</h4>
                        <p>Koperasi Desa Merah Putih menyediakan berbagai jenis produk simpanan untuk anggota:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li><strong>Simpanan Pokok:</strong> Simpanan wajib untuk menjadi anggota koperasi</li>
                            <li><strong>Simpanan Wajib:</strong> Simpanan rutin yang harus dibayar setiap bulan</li>
                            <li><strong>Simpanan Sukarela:</strong> Simpanan yang dapat disetorkan kapan saja</li>
                        </ul>
                        <p>Semua simpanan akan mendapatkan bunga sesuai dengan ketentuan koperasi dan dapat ditarik sesuai dengan jenis simpanannya.</p>
                    `
            },
            pinjaman: {
                title: "Pinjaman",
                icon: "💳",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Fasilitas Pinjaman Dana</h4>
                        <p>Koperasi menyediakan berbagai jenis pinjaman untuk memenuhi kebutuhan anggota:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li><strong>Pinjaman Konsumtif:</strong> Untuk kebutuhan sehari-hari</li>
                            <li><strong>Pinjaman Produktif:</strong> Untuk modal usaha</li>
                            <li><strong>Pinjaman Khusus:</strong> Untuk keperluan mendesak</li>
                            <li><strong>Pinjaman Jangka Pendek:</strong> Pinjaman dengan tenor singkat</li>
                        </ul>
                        <p>Proses pengajuan pinjaman mudah dengan persyaratan yang ringan dan bunga yang kompetitif.</p>
                    `
            },
            haji: {
                title: "Tabungan Haji/Umroh",
                icon: "🕋",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Tabungan Haji/Umroh</h4>
                        <p>Program tabungan khusus untuk persiapan ibadah haji/umroh:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Setoran fleksibel sesuai kemampuan</li>
                            <li>Kerja sama dengan travel haji/umrah terkemuka</li>
                            <li>Pencairan dapat dilakukan untuk keperluan haji/umroh</li>
                            <li>Pendampingan persiapan dokumen haji/umroh</li>
                        </ul>
                        <p>Tabungan ini membantu anggota mempersiapkan biaya haji/umroh secara bertahap dan terencana.</p>
                    `
            },
            kurban: {
                title: "Tabungan Kurban",
                icon: "🐄",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Tabungan Khusus Kurban</h4>
                        <p>Program tabungan untuk persiapan ibadah kurban:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Setoran rutin setiap bulan</li>
                            <li>Pencairan khusus untuk pembelian hewan kurban</li>
                            <li>Pendampingan pemilihan hewan kurban</li>
                            <li>Hewan kurban dijamin sehat dan sesuai syariat</li>
                        </ul>
                        <p>Tabungan ini membantu anggota mempersiapkan dana kurban dengan terencana dan mudah.</p>
                    `
            },
            apotek: {
                title: "Apotek",
                icon: "⚕️",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Marketplace Produk Apotek</h4>
                        <p>Layanan marketplace untuk produk kesehatan dan obat-obatan:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Obat-obatan dengan resep dokter</li>
                            <li>Vitamin dan suplemen kesehatan</li>
                            <li>Alat kesehatan dan perawatan</li>
                            <li>Konsultasi kesehatan gratis</li>
                            <li>Pengiriman ke rumah anggota</li>
                        </ul>
                        <p>Anggota dapat membeli produk kesehatan dengan harga yang lebih terjangkau dan kualitas terjamin.</p>
                    `
            },
            klinik: {
                title: "Klinik",
                icon: "🏥",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Layanan Kesehatan</h4>
                        <p>Klinik koperasi menyediakan layanan kesehatan untuk anggota:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Pemeriksaan kesehatan umum</li>
                            <li>Konsultasi dokter</li>
                            <li>Pemeriksaan laboratorium</li>
                            <li>Imunisasi dan vaksinasi</li>
                            <li>Pertolongan pertama</li>
                        </ul>
                        <p>Layanan kesehatan dengan biaya terjangkau dan kualitas yang baik untuk anggota koperasi.</p>
                    `
            },
            kantor: {
                title: "Kantor Koperasi",
                icon: "🏢",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Kantor Pusat Koperasi</h4>
                        <p>Kantor koperasi sebagai pusat layanan untuk anggota:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Pelayanan administrasi koperasi</li>
                            <li>Pembayaran simpanan dan pinjaman</li>
                            <li>Konsultasi keuangan</li>
                            <li>Rapat anggota dan pengurus</li>
                            <li>Pendidikan dan pelatihan</li>
                        </ul>
                        <p>Kantor koperasi buka setiap hari kerja untuk melayani kebutuhan anggota dengan ramah dan profesional.</p>
                    `
            },
            sembako: {
                title: "Sembako",
                icon: "🛒",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Marketplace Sembako</h4>
                        <p>Layanan marketplace untuk produk sembako dan kebutuhan pokok:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Beras, gula, minyak goreng</li>
                            <li>Tepung, garam, bumbu dapur</li>
                            <li>Makanan kaleng dan instan</li>
                            <li>Produk kebersihan rumah tangga</li>
                            <li>Pengiriman ke rumah anggota</li>
                        </ul>
                        <p>Anggota dapat membeli sembako dengan harga yang lebih terjangkau dan kualitas terjamin.</p>
                    `
            },
            gudang: {
                title: "Gudang",
                icon: "🏭",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Gudang Penyimpanan</h4>
                        <p>Gudang koperasi untuk penyimpanan produk dan inventaris:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Penyimpanan produk sembako</li>
                            <li>Penyimpanan produk apotek</li>
                            <li>Inventaris koperasi</li>
                            <li>Pengelolaan stok barang</li>
                            <li>Distribusi ke berbagai unit</li>
                        </ul>
                        <p>Gudang dikelola dengan sistem yang terorganisir untuk memastikan ketersediaan produk yang konsisten.</p>
                    `
            },
            logistik: {
                title: "Logistik",
                icon: "🚚",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Layanan Logistik</h4>
                        <p>Layanan pengiriman dan distribusi produk koperasi:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Pengiriman produk ke rumah anggota</li>
                            <li>Distribusi antar unit koperasi</li>
                            <li>Pengiriman pesanan marketplace</li>
                            <li>Layanan antar jemput</li>
                            <li>Tracking pengiriman real-time</li>
                        </ul>
                        <p>Layanan logistik yang cepat dan aman untuk memastikan produk sampai ke tangan anggota dengan baik.</p>
                    `
            },
            shu: {
                title: "SHU",
                icon: "💰",
                content: `
                        <h4 style="color: #b91c1c; margin-bottom: 1rem;">Sisa Hasil Usaha</h4>
                        <p>Pembagian Sisa Hasil Usaha (SHU) berdasarkan partisipasi anggota:</p>
                        <ul style="margin: 1rem 0; padding-left: 1.5rem;">
                            <li>Pembagian berdasarkan simpanan</li>
                            <li>Pembagian berdasarkan transaksi</li>
                            <li>Pembagian berdasarkan partisipasi</li>
                            <li>Pencairan SHU tahunan</li>
                            <li>Laporan keuangan transparan</li>
                        </ul>
                        <p>SHU dibagikan secara adil kepada anggota sesuai dengan kontribusi dan partisipasi masing-masing.</p>
                    `
            }
        };

        // Fungsi untuk membuka modal
        function openModal(featureKey) {
            const data = featureData[featureKey];
            if (data) {
                document.getElementById('modalTitle').textContent = data.title;
                document.getElementById('modalIcon').textContent = data.icon;
                document.getElementById('modalContent').innerHTML = data.content;
                document.getElementById('modalOverlay').style.display = 'flex';
            }
        }

        // Fungsi untuk menutup modal
        function closeModal() {
            document.getElementById('modalOverlay').style.display = 'none';
        }

        // Menutup modal ketika klik di luar modal
        document.getElementById('modalOverlay').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Menutup modal dengan tombol ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });

        // Hamburger menu toggle
        function toggleMobileMenu() {
            const mobileMenu = document.getElementById('mobileMenu');
            const hamburgerMenu = document.querySelector('.hamburger-menu');
            mobileMenu.style.display = mobileMenu.style.display === 'flex' ? 'none' : 'flex';
            hamburgerMenu.classList.toggle('active'); // Add active class for animation
        }
    </script>
</body>

</html>