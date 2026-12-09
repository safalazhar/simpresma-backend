<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SIMPRESMA Backend API — Sistem Manajemen Prestasi Mahasiswa UNEJ</title>
    <meta name="description" content="REST API Portal resmi SIMPRESMA untuk pengelolaan pengajuan prestasi, verifikasi program studi, konversi SKS mata kuliah, dan penerbitan SK final.">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url('/') }}">

    <meta property="og:type" content="website">
    <meta property="og:title" content="SIMPRESMA Backend API — Universitas Jember">
    <meta property="og:description" content="Layanan backend REST API terpisah untuk alur Mahasiswa, Verifikator, Tendik, Wadek, dan Kaprodi pada SIMPRESMA.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:site_name" content="SIMPRESMA API">

    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="SIMPRESMA Backend API — Universitas Jember">
    <meta name="twitter:description" content="Portal dokumentasi dan pengujian endpoint REST API SIMPRESMA untuk 5 peran SRS.">

    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'WebAPI',
        'name' => 'SIMPRESMA Backend REST API',
        'description' => 'REST API untuk sistem manajemen prestasi mahasiswa dan konversi SKS Fakultas Ilmu Komputer Universitas Jember.',
        'url' => url('/'),
        'documentation' => url('/llms.txt'),
        'provider' => [
            '@type' => 'CollegeOrUniversity',
            'name' => 'Fakultas Ilmu Komputer, Universitas Jember',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>

    <style>
        :root {
            --bg-page: #f8fafc;
            --bg-surface: #ffffff;
            --bg-header: #0f172a;
            --bg-code: #0f172a;
            --bg-muted: #f1f5f9;
            --text-primary: #0f172a;
            --text-secondary: #334155;
            --text-inverse: #ffffff;
            --border-color: #cbd5e1;
            --brand-primary: #1d4ed8;
            --brand-primary-hover: #1e40af;
            --success-bg: #ecfdf5;
            --success-text: #065f46;
            --success-border: #a7f3d0;
            --error-bg: #fef2f2;
            --error-text: #991b1b;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            background-color: var(--bg-page);
            color: var(--text-primary);
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            line-height: 1.5;
            overflow-x: hidden;
        }

        a:focus-visible, button:focus-visible, select:focus-visible {
            outline: 3px solid #2563eb;
            outline-offset: 2px;
        }

        .container {
            width: 100%;
            max-width: 1120px;
            margin: 0 auto;
            padding: 0 16px;
        }

        .site-header {
            background-color: var(--bg-header);
            color: var(--text-inverse);
            padding: 28px 0;
            border-bottom: 4px solid #1d4ed8;
        }

        .header-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .eyebrow {
            display: inline-block;
            background-color: #1e293b;
            color: #e2e8f0;
            border: 1px solid #334155;
            border-radius: 6px;
            padding: 4px 10px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.03em;
            text-transform: uppercase;
        }

        h1 {
            margin: 10px 0 6px;
            font-size: 28px;
            line-height: 1.25;
            font-weight: 700;
            color: var(--text-inverse);
        }

        .subtitle {
            margin: 0;
            color: #cbd5e1;
            font-size: 15px;
            max-width: 680px;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background-color: var(--success-bg);
            color: var(--success-text);
            border: 1px solid var(--success-border);
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            min-height: 44px;
        }

        main {
            padding: 28px 0 48px;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .card {
            background-color: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 20px;
        }

        .card h2, .card h3 {
            margin: 0 0 8px;
            font-size: 18px;
            font-weight: 700;
            color: var(--text-primary);
        }

        .card p {
            margin: 0;
            color: var(--text-secondary);
            font-size: 14px;
        }

        .btn-group {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 16px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            min-width: 44px;
            padding: 10px 16px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            background-color: var(--bg-surface);
            color: var(--text-primary);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }

        .btn:hover {
            background-color: var(--bg-muted);
        }

        .btn-primary {
            background-color: var(--brand-primary);
            border-color: var(--brand-primary);
            color: var(--text-inverse);
        }

        .btn-primary:hover {
            background-color: var(--brand-primary-hover);
        }

        .terminal {
            margin-top: 16px;
            background-color: var(--bg-code);
            color: #e2e8f0;
            border-radius: 8px;
            padding: 16px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 13px;
            line-height: 1.5;
            overflow-x: auto;
            max-height: 360px;
            white-space: pre-wrap;
            word-break: break-word;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            font-size: 14px;
        }

        .table-wrap {
            overflow-x: auto;
        }

        th, td {
            text-align: left;
            padding: 12px 10px;
            border-bottom: 1px solid var(--border-color);
            vertical-align: top;
        }

        th {
            font-weight: 700;
            color: var(--text-primary);
            background-color: var(--bg-muted);
        }

        code {
            background-color: var(--bg-muted);
            color: var(--text-primary);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 13px;
        }

        .site-footer {
            border-top: 1px solid var(--border-color);
            background-color: var(--bg-surface);
            padding: 16px 0;
            color: var(--text-secondary);
            font-size: 13px;
        }

        .site-footer a {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 0 8px;
            color: var(--brand-primary);
            font-weight: 600;
        }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="container header-row">
            <div>
                <span class="eyebrow">SIMPRESMA Standalone Backend • Laravel 12</span>
                <h1>SIMPRESMA REST API Portal</h1>
                <p class="subtitle">Backend terpisah untuk alur Mahasiswa, Verifikator, Tendik, Wadek, dan Kaprodi Fakultas Ilmu Komputer Universitas Jember.</p>
            </div>
            <div id="health-status" class="status-pill" aria-live="polite">
                Memeriksa status layanan...
            </div>
        </div>
    </header>

    <main class="container">
        <section class="grid" aria-label="Ringkasan Arsitektur API">
            <article class="card">
                <h2>5 Peran SRS</h2>
                <p>Mahasiswa, Verifikator (scope Prodi), Tendik (read-only + upload SK PDF), Wadek (Superadmin), dan Kaprodi (monitoring khusus Prodi).</p>
            </article>
            <article class="card">
                <h2>Alur Lengkap &amp; Perbaikan</h2>
                <p>Mendukung revisi pengajuan ditolak, upload serta preview PDF asli hingga 10MB, pemilihan mata kuliah terikat bidang &amp; SKS, dan manajemen hak akses.</p>
            </article>
            <article class="card">
                <h2>Keamanan &amp; Audit</h2>
                <p>Sanctum Bearer Auth, proteksi RBAC/IDOR per prodi dan kepemilikan, sanitasi XSS, validasi SafeUrl anti-SSRF, serta header keamanan HTTP.</p>
            </article>
        </section>

        <section class="card" aria-labelledby="tester-heading">
            <h2 id="tester-heading">Penguji Endpoint API Langsung</h2>
            <p>Uji koneksi database, daftar akun simulasi, serta respon dashboard untuk 5 peran SRS langsung dari browser.</p>

            <div class="btn-group">
                <button type="button" class="btn btn-primary" onclick="fetchPublic('/api/health')">Cek /api/health</button>
                <button type="button" class="btn" onclick="fetchPublic('/api/auth/mock-accounts')">Daftar Akun Mock</button>
                <button type="button" class="btn" onclick="testRole('mahasiswa@fasilkom.unej.ac.id', '/api/mahasiswa/dashboard')">Uji Role Mahasiswa</button>
                <button type="button" class="btn" onclick="testRole('verifikator.ti@fasilkom.unej.ac.id', '/api/verifikator/dashboard')">Uji Role Verifikator</button>
                <button type="button" class="btn" onclick="testRole('tendik@fasilkom.unej.ac.id', '/api/tendik/dashboard')">Uji Role Tendik</button>
                <button type="button" class="btn" onclick="testRole('wadek@fasilkom.unej.ac.id', '/api/wadek/dashboard')">Uji Role Wadek</button>
                <button type="button" class="btn" onclick="testRole('kaprodi.si@fasilkom.unej.ac.id', '/api/kaprodi/dashboard')">Uji Role Kaprodi</button>
            </div>

            <pre id="api-output" class="terminal" aria-live="polite">Pilih salah satu tombol di atas untuk melihat respons JSON langsung dari server.</pre>
        </section>

        <section class="card" style="margin-top: 24px;" aria-labelledby="routes-heading">
            <h2 id="routes-heading">Daftar Modul Endpoint Utama</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Modul / Role</th>
                            <th>Endpoint Utama</th>
                            <th>Fungsi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Auth &amp; Profil</td>
                            <td><code>POST /api/auth/login</code>, <code>POST /api/auth/mock-login</code>, <code>POST /api/auth/switch-role</code>, <code>PUT /api/auth/profile</code></td>
                            <td>Autentikasi Sanctum, simulasi mock access, switch role (diblokir untuk Wadek), pembaruan profil.</td>
                        </tr>
                        <tr>
                            <td>Mahasiswa</td>
                            <td><code>GET/POST /api/mahasiswa/pengajuan</code>, <code>POST /api/mahasiswa/pengajuan/{id}/revisi</code>, <code>POST .../pilih-matkul</code>, <code>GET .../download-sk</code></td>
                            <td>Pengajuan prestasi (PDF/link), perbaikan pengajuan ditolak, pilih matkul sesuai bidang &amp; rentang SKS, unduh SK.</td>
                        </tr>
                        <tr>
                            <td>Verifikator</td>
                            <td><code>GET /api/verifikator/pengajuan</code>, <code>POST .../terima</code>, <code>POST .../tolak</code>, <code>CRUD /api/verifikator/matriks</code></td>
                            <td>Verifikasi sesuai scope Prodi, penetapan Bidang, serta pengelolaan Master Data SKS &amp; Nilai.</td>
                        </tr>
                        <tr>
                            <td>Tendik</td>
                            <td><code>GET /api/tendik/pengajuan</code>, <code>POST /api/tendik/pengajuan/{id}/upload-sk</code>, <code>GET /api/tendik/export</code></td>
                            <td>Pemantauan konversi read-only, unggah SK Final PDF maks 10MB, dan ekspor Excel.</td>
                        </tr>
                        <tr>
                            <td>Wadek (Superadmin)</td>
                            <td><code>CRUD /api/wadek/accounts/*/roles</code>, <code>CRUD /api/wadek/bidang</code>, <code>CRUD /api/wadek/bidang-mata-kuliah</code>, <code>GET /api/wadek/monitoring</code></td>
                            <td>Manajemen hak akses (Verifikator/Tendik/Kaprodi), Master Bidang &amp; Pemetaan MK, monitoring &amp; ekspor lintas prodi.</td>
                        </tr>
                        <tr>
                            <td>Kaprodi</td>
                            <td><code>GET /api/kaprodi/dashboard</code>, <code>GET /api/kaprodi/monitoring</code>, <code>GET /api/kaprodi/rekap</code>, <code>GET /api/kaprodi/performa-verifikator</code>, <code>GET /api/kaprodi/export</code></td>
                            <td>Pemantauan terisolasi khusus Program Studi sendiri secara read-only serta ekspor laporan prodi.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container">
            SIMPRESMA Backend API • Fakultas Ilmu Komputer, Universitas Jember •
            <a href="{{ url('/api/health') }}">Health JSON</a> •
            <a href="{{ url('/llms.txt') }}">llms.txt</a> •
            <a href="{{ url('/sitemap.xml') }}">sitemap.xml</a>
        </div>
    </footer>

    <script>
        const outputEl = document.getElementById('api-output');
        const healthEl = document.getElementById('health-status');

        async function fetchPublic(url) {
            outputEl.textContent = 'Memuat ' + url + '...';
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const json = await res.json();
                outputEl.textContent = 'HTTP ' + res.status + ' ' + url + '\n\n' + JSON.stringify(json, null, 2);
            } catch (err) {
                outputEl.textContent = 'Gagal memuat ' + url + ': ' + err.message;
            }
        }

        async function testRole(email, targetEndpoint) {
            outputEl.textContent = 'Login mock sebagai ' + email + '...';
            try {
                const loginRes = await fetch('/api/auth/mock-login', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ email })
                });
                const loginData = await loginRes.json();
                if (!loginRes.ok || !loginData?.data?.token) {
                    outputEl.textContent = 'Gagal login mock:\n' + JSON.stringify(loginData, null, 2);
                    return;
                }

                const token = loginData.data.token;
                const dataRes = await fetch(targetEndpoint, {
                    headers: {
                        'Accept': 'application/json',
                        'Authorization': 'Bearer ' + token
                    }
                });
                const dataJson = await dataRes.json();
                outputEl.textContent =
                    'Akun: ' + loginData.data.user.nama + ' (' + loginData.data.user.active_display_role + ')\n' +
                    'Endpoint: HTTP ' + dataRes.status + ' ' + targetEndpoint + '\n\n' +
                    JSON.stringify(dataJson, null, 2);
            } catch (err) {
                outputEl.textContent = 'Gagal menguji role: ' + err.message;
            }
        }

        (async function checkInitialHealth() {
            try {
                const res = await fetch('/api/health', { headers: { 'Accept': 'application/json' } });
                const json = await res.json();
                if (res.ok && json.status === 'healthy') {
                    healthEl.textContent = 'Layanan Sehat (DB: ' + json.services.database + ')';
                } else {
                    healthEl.textContent = 'Degraded (' + (json.status || res.status) + ')';
                }
            } catch (e) {
                healthEl.textContent = 'Gagal memeriksa status';
            }
        })();
    </script>
</body>
</html>
