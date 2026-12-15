# Laporan Deployment Aplikasi Antrenol (FP_PBKK) di Microsoft Azure

**Tanggal:** 13–14 Desember 2026  
**Aplikasi:** Antrenol (Sistem Pre-Order Makanan Kantin Multi-Tenant — CodeIgniter 4 + SPA)  
**Repository:** `FP_PBKK` (`master`)

---

## 1. Ringkasan Eksekutif

### Kondisi Awal & Permasalahan
1. **Frontend dan Backend Masih Tergabung (Monolith):** Seluruh aplikasi (API CodeIgniter 4 dan file statis SPA/landing page) dilayani oleh satu container Apache di Azure VM.
2. **Website *Not Secure* (Tanpa HTTPS):** Aplikasi hanya berjalan di HTTP port 80 (`http://172.197.201.37/` / `http://antrenol.malaysiawest.cloudapp.azure.com/`). Port 443 tidak memiliki web server/TLS terminator sehingga akses HTTPS mengalami *connection timeout*.
3. **Login Demo Gagal (`401 Unauthorized`):** Database produksi di Azure VM belum menjalankan `DatabaseSeeder` (baru menjalankan `RoleSeeder`, `SettingsSeeder`, dan `CategorySeeder`), sehingga akun demo & admin belum tersedia.

### Solusi yang Diimplementasikan
1. **Pemisahan Frontend & Backend:**
   - **Frontend** dideploy sebagai aplikasi statis terpisah ke **Azure Static Web Apps** (`antrenol-web`, region `eastasia`, SKU Free) dengan HTTPS otomatis di `https://black-sky-0fdf0f700.4.azurestaticapps.net/`.
   - **Backend API** tetap berjalan di **Azure VM** (`PBKK`, `PBKK_group`, `malaysiawest`) sebagai API-only service di `https://antrenol.malaysiawest.cloudapp.azure.com/`.
2. **Enkripsi HTTPS Otomatis (Padlock / Secure):**
   - Menambahkan **Caddy (`caddy:2-alpine`)** sebagai reverse proxy di depan container CodeIgniter 4 untuk menerbitkan serta memperpanjang sertifikat TLS **Let's Encrypt** secara otomatis dan mengalihkan seluruh request HTTP ke HTTPS (`308 Permanent Redirect`).
3. **Dukungan Cross-Origin (CORS, Cookie, & CSRF):**
   - Mengaktifkan CORS dinamis dengan `supportsCredentials: true`, cookie `Secure; HttpOnly; SameSite=None`, catch-all preflight `OPTIONS`, serta bootstrap token CSRF otomatis di client API frontend.
4. **Seeding Data Awal & Akun Demo:**
   - Menjalankan `DatabaseSeeder` pada database produksi di Azure VM agar katalog (tenant, menu, kategori) dan akun demo langsung aktif.

---

## 2. Arsitektur Sistem & Daftar Resource Azure

| Komponen | Layanan Azure | Nama Resource / Detail | Region | URL / Endpoint |
| :--- | :--- | :--- | :--- | :--- |
| **Frontend (SPA + Landing)** | Azure Static Web Apps | `antrenol-web` (Free) | `eastasia` | `https://black-sky-0fdf0f700.4.azurestaticapps.net/` |
| **Backend API + DB** | Azure Virtual Machine | `PBKK` (`PBKK_group`) | `malaysiawest` | `https://antrenol.malaysiawest.cloudapp.azure.com/` |
| **Public IP** | Azure Public IP Address | `PBKK-ip` (Static, DNS label: `antrenol`) | `malaysiawest` | `172.197.201.37` |
| **Firewall** | Network Security Group | `PBKK-nsg` (Allow TCP `80`, `443`, `22`) | `malaysiawest` | — |

Alur komunikasi produksi:
- **Browser → Frontend:** `https://black-sky-0fdf0f700.4.azurestaticapps.net/` (Azure Static Web Apps melayani `index.html`, `app.html`, CSS, JS, dan aset statis).
- **Frontend → Backend API:** `fetch(..., { credentials: 'include' })` ke `https://antrenol.malaysiawest.cloudapp.azure.com/...` melalui Caddy (TLS termination) → Apache/PHP 8.4 (CodeIgniter 4) → MySQL 8.4.
- **Browser → Backend (Navigasi HTML langsung):** Request dengan header `Accept: text/html` ke domain backend otomatis di-redirect (`302 Found`) ke URL frontend.

---

## 3. Rincian Perubahan Kode

### 3.1 Backend (CodeIgniter 4 & Docker)
| File | Perubahan | Tujuan |
| :--- | :--- | :--- |
| `Dockerfile` | Menambahkan `SetEnvIf X-Forwarded-Proto "https" HTTPS=on` di `foodorder.conf` | Membuat Apache/PHP mengenali request dari Caddy sebagai HTTPS (`$request->isSecure() === true`) |
| `app/Config/Cors.php` | Menambahkan `__construct()` membaca `CORS_ALLOWED_ORIGINS` | Mengaktifkan CORS lintas origin dengan `supportsCredentials = true`, `allowedHeaders` (`Content-Type`, `Accept`, `X-Requested-With`, `X-CSRF-TOKEN`), dan `exposedHeaders` (`X-CSRF-TOKEN`, `Content-Disposition`) |
| `app/Config/Filters.php` | Menambahkan `'cors'` pada `$globals['before']` (sebelum `'csrf'`) dan `$globals['after']` | Memastikan preflight `OPTIONS` dijawab sebelum validasi CSRF dan seluruh response membawa header CORS |
| `app/Config/Routes.php` | Menambahkan `$routes->options('(:any)', static fn () => service('response')->setStatusCode(204));` | Menjamin semua endpoint API merespons preflight `OPTIONS` dengan `204 No Content` |
| `app/Filters/SpaLandingFilter.php` | Redirect `302` ke `FRONTEND_URL` saat `env('FRONTEND_URL')` terisi dan request meminta HTML | Mengarahkan pengunjung browser pada `/` ke frontend terpisah tanpa mengganggu klien JSON API |
| `app/Controllers/SpaController.php` | Redirect `302` ke `FRONTEND_URL` + path/query saat `FRONTEND_URL` terisi; mengganti `{{API_BASE}}` dengan `''` untuk mode lokal | Memisahkan penyajian HTML SPA dari backend produksi sambil menjaga kompatibilitas dev lokal |

### 3.2 Frontend (SPA Statis)
| File | Perubahan | Tujuan |
| :--- | :--- | :--- |
| `public/app.html` | Menambahkan `<meta name="api-base" content="{{API_BASE}}">` | Menyuntikkan base URL backend API saat proses build statis |
| `public/app/js/api.js` | Menambahkan `API_BASE` & `apiUrl()`, mengubah `credentials` ke `'include'`, dan bootstrap `GET /login` sebelum mutasi jika `csrfToken` kosong | Mengarahkan panggilan API ke domain backend terpisah dengan cookie sesi & token CSRF lintas origin |
| `public/app/js/pages/customer.js` | Menggunakan `apiUrl()` untuk `t.logo` dan `orders/{code}/qr.svg` | Memuat logo tenant dan QR pickup dari origin backend |
| `public/app/js/pages/merchant.js` | Menggunakan `apiUrl()` untuk `m.photo` | Memuat pratinjau foto menu upload dari origin backend |
| `public/app/js/pages/public.js` | Menggunakan `apiUrl()` untuk `t.logo` | Memuat logo tenant di halaman katalog & detail kios dari origin backend |
| `public/app/js/ui.js` | Menggunakan `apiUrl()` untuk `menu.photo` | Memuat foto menu hasil upload dari origin backend (aset statis tetap menggunakan `url()`) |

### 3.3 Konfigurasi Produksi & Build Script
- **`azure/Caddyfile`:** Reverse proxy untuk `antrenol.malaysiawest.cloudapp.azure.com` → `app:80` dengan TLS Let's Encrypt otomatis.
- **`compose.prod.yaml`:** Stack Docker Compose produksi standalone (`caddy`, `app`, `db`) dengan:
  - `app_baseURL: "https://antrenol.malaysiawest.cloudapp.azure.com/"`
  - `cookie_secure: "true"`, `cookie_samesite: "None"`
  - `CORS_ALLOWED_ORIGINS` & `FRONTEND_URL` dari `.env.docker`
  - Port 80/443 hanya dipegang oleh `caddy`; volume `mysql_data` dipertahankan agar data database tidak hilang.
- **`scripts/build-frontend.ps1`:** Membangun folder statis `build/frontend/` (tanpa file PHP), menghasilkan `index.html`, `app.html` (dengan `API_BASE` produksi), dan `staticwebapp.config.json` untuk SPA fallback.

---

## 4. Langkah Deployment yang Dijalankan

1. **Verifikasi Syntax PHP Lokal:**
   ```powershell
   php -l app/Config/Cors.php
   php -l app/Config/Filters.php
   php -l app/Config/Routes.php
   php -l app/Controllers/SpaController.php
   php -l app/Filters/SpaLandingFilter.php
   ```
2. **Registrasi Provider & Pembuatan Azure Static Web Apps:**
   ```powershell
   .\build\azure-cli\bin\az.cmd provider register --namespace Microsoft.Web --wait
   .\build\azure-cli\bin\az.cmd staticwebapp create -n antrenol-web -g PBKK_group -l eastasia --sku Free -o json
   ```
3. **Build & Deploy Frontend Statis:**
   ```powershell
   .\scripts\build-frontend.ps1 -ApiBase "https://antrenol.malaysiawest.cloudapp.azure.com/"
   $token = .\build\azure-cli\bin\az.cmd staticwebapp secrets list -n antrenol-web -g PBKK_group --query properties.apiKey -o tsv
   npx --yes @azure/static-web-apps-cli deploy ./build/frontend --deployment-token $token --env production
   ```
4. **Deploy Backend + Caddy HTTPS ke Azure VM (`PBKK`):**
   - Mengemas file backend terkait (`Dockerfile`, `compose.prod.yaml`, `azure/Caddyfile`, dan file `app/` yang diubah) ke `build/backend-patch.tar.gz`.
   - Mengirim dan mengekstrak ke `/home/ferdi/fp-pbkk` melalui `az vm run-command invoke`, menambahkan `FRONTEND_URL=https://black-sky-0fdf0f700.4.azurestaticapps.net` ke `.env.docker`, lalu menjalankan:
     ```bash
     docker compose -f compose.prod.yaml --env-file .env.docker up -d --build --remove-orphans
     ```
5. **Seeding Database Produksi:**
   ```powershell
   .\build\azure-cli\bin\az.cmd vm run-command invoke -g PBKK_group -n PBKK --command-id RunShellScript --scripts "docker exec --user www-data fp-pbkk-app-1 php spark db:seed DatabaseSeeder --no-header"
   ```

---

## 5. Troubleshooting Selama Deployment

| Kendala | Penyebab | Penyelesaian |
| :--- | :--- | :--- |
| `MissingSubscriptionRegistration` saat membuat Static Web App | Namespace `Microsoft.Web` belum terdaftar pada subscription Azure | Menjalankan `az provider register --namespace Microsoft.Web --wait` |
| `The command line is too long` pada `az vm run-command invoke` | Payload base64 inline melebihi batas panjang command line Windows | Menyimpan skrip ke `build/vm-deploy.sh` dan memanggil `--scripts "@build/vm-deploy.sh"` |
| `HEAD` check (`curl -I`) mengembalikan `404` | Router CodeIgniter 4 mendaftarkan rute sebagai `GET`, bukan `HEAD` | Melakukan verifikasi dengan request `GET` (`curl.exe -sS -i`) |
| Login demo mengembalikan `401 Unauthorized` | Container produksi baru menjalankan `RoleSeeder`, `SettingsSeeder`, `CategorySeeder` (belum `DatabaseSeeder`) | Menjalankan `php spark db:seed DatabaseSeeder --no-header` di container `fp-pbkk-app-1` |

---

## 6. Hasil Verifikasi End-to-End

Seluruh verifikasi HTTPS dilakukan **tanpa flag `-k`** (validasi sertifikat TLS aktif):

| Pengujian | Endpoint / Target | Hasil Teramati |
| :--- | :--- | :--- |
| **Frontend Landing Page (HTTPS)** | `GET https://black-sky-0fdf0f700.4.azurestaticapps.net/` | `200 OK` (`text/html`, `40381` bytes) |
| **Frontend SPA Fallback (HTTPS)** | `GET https://black-sky-0fdf0f700.4.azurestaticapps.net/menu` | `200 OK` (`text/html`, memuat `<meta name="api-base" content="https://antrenol.malaysiawest.cloudapp.azure.com/">`) |
| **Backend HTTP → HTTPS Redirect** | `GET http://antrenol.malaysiawest.cloudapp.azure.com/` | `308 Permanent Redirect` → `https://antrenol.malaysiawest.cloudapp.azure.com/` |
| **Backend API Katalog (HTTPS)** | `GET https://antrenol.malaysiawest.cloudapp.azure.com/` | `200 OK`, sertifikat Let's Encrypt valid, JSON berisi `2` tenant, `4` menu, `3` kategori |
| **Backend HTML Redirect ke Frontend** | `GET https://antrenol.malaysiawest.cloudapp.azure.com/` (`Accept: text/html`) | `302 Found` → `Location: https://black-sky-0fdf0f700.4.azurestaticapps.net/` |
| **CORS Preflight** | `OPTIONS https://antrenol.malaysiawest.cloudapp.azure.com/login` | `204 No Content`, header `Access-Control-Allow-Origin` & `Access-Control-Allow-Credentials: true` |
| **Login Cross-Origin & Session** | `GET /login` → `POST /login` (`customer1@foodorder.test`) → `GET /me` | Seluruhnya `200 OK`, cookie `ci_session=...; secure; HttpOnly; SameSite=None` |

---

## 7. Panduan Redeploy & Custom Domain ke Depan

- **Update Frontend (`public/`):** Jalankan ulang `.\scripts\build-frontend.ps1 -ApiBase "https://antrenol.malaysiawest.cloudapp.azure.com/"` lalu `npx --yes @azure/static-web-apps-cli deploy ./build/frontend --deployment-token $token --env production`.
- **Update Backend (`app/`, `Dockerfile`, `compose.prod.yaml`):** Kirim file terbaru ke `/home/ferdi/fp-pbkk` di VM `PBKK`, lalu jalankan `docker compose -f compose.prod.yaml --env-file .env.docker up -d --build`.
- **Ganti ke Custom Domain (mis. `antrenol.com` & `api.antrenol.com`):**
  1. Tambahkan custom domain di Azure Portal pada Static Web App `antrenol-web` dan arahkan DNS di registrar.
  2. Buat A record `api` → `172.197.201.37` di registrar.
  3. Perbarui `azure/Caddyfile`, `app_baseURL` di `compose.prod.yaml`, dan `FRONTEND_URL` di `.env.docker` pada VM, lalu rebuild container.
  4. Rebuild & redeploy frontend dengan `-ApiBase "https://api.antrenol.com/"`.
