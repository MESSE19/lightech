# LightYearTech Library

**Knowledge Without Boundaries**

LightYearTech Library is a production-ready, zero-Node.js PHP 8.2+ educational digital library built for **ZIMSEC** and **Cambridge Assessment International Education** curricula across all educational levels.

Public visitors can browse, search, preview PDFs, and download authorized educational resources for free without creating an account. On Android/mobile devices, the platform behaves as an installable **Progressive Web App (PWA)** with a bottom navigation bar, mobile drawer, and touch-friendly filter sheet; on desktop, it presents a clean, structured library website (navy, warm paper and serif headings).

---

## Key Features

- **Curricula & Dynamic Categories**: Pre-seeded with ZIMSEC (ECD A & B through Form 6 A Level) and Cambridge International (Early Years through International A Level), 31 subjects, and 19 resource types — all dynamically manageable from the Admin Dashboard.
- **Public Library & Smart Search**: Multi-term search across titles, syllabus codes, subjects, years, paper numbers, and keywords (e.g. `Cambridge Mathematics 0580 Paper 2`), live search suggestions, multi-faceted filtering, grid/list views, and server-side pagination.
- **Controlled Preview & Download Engine**: Private file storage outside `public/`, inline PDF/image preview without inflating download counts, chunked streaming (`64 KB` buffers) with HTTP `Range` (`206 Partial Content`) resume support for slow connections, and full download tracking.
- **Administrator Portal**: Role-based access control (`Super Administrator`, `Content Administrator`, `Library Moderator`), drag-and-drop single & bulk uploads, SHA-256 duplicate detection, automatic filename metadata extraction, companion resource linking (Question Paper ↔ Marking Scheme), analytics charts, request/report workflows, and audit logging.
- **Security**: PDO prepared statements, CSRF tokens on every POST form, `password_hash` / `password_verify`, session regeneration, login rate limiting, `finfo` MIME validation, executable extension blocking, directory traversal protection, and strict HTTP security headers.

---

## Document covers and preview

- **Cards show page 1 of the PDF, not a generic thumbnail.** When an administrator opens **Documents** (`/admin/resources`), any PDF without a cover is rendered in the browser with PDF.js and saved as a ~20 KB JPEG (`storage/thumbnails/auto-*.jpg`). Visitors then load that small image instead of the PDF. This needs no Imagick or Ghostscript on the server, so it works on any PHP host.
- A cover uploaded by hand always wins and is never overwritten. If the file of a document is replaced, its automatic cover is cleared and regenerated.
- If a PDF has no stored cover yet, the public card renders page 1 itself. It fetches only the bytes needed, because `/preview/{uuid}` supports HTTP Range. With Data Saver turned on, it skips this and shows a typographic cover instead.
- The document page has a built-in viewer (PDF.js): pages load as you scroll, with zoom and full screen. This also works on Android, where Chrome cannot show PDFs inside a page.
- PDF.js (Apache-2.0) and the fonts IBM Plex Sans and Source Serif 4 (SIL OFL) are self-hosted under `public/assets/`. No CDN is used, and the Content Security Policy stays `'self'`.

## Brand colours

All colours, fonts and radii are CSS variables at the top of `public/assets/css/app.css` (`--primary`, `--accent`, `--bg`, …). Change them there to re-theme the public site and the admin area together.

## Project Structure

```text
app/
├── Controllers/
├── Core/
├── Helpers/
├── Middleware/
├── Models/
├── Services/
└── Views/
config/
database/
├── migrations/
├── schema.sql
├── sqlite_schema.sql
├── Seeder.php
└── migrate.php
public/
├── assets/
├── .htaccess
├── index.php
├── manifest.webmanifest
├── sw.js
routes/web.php
storage/
├── resources/
├── thumbnails/
├── cache/
└── logs/
tests/
```

---

## XAMPP Installation Instructions (Local Development)

1. Copy the project folder into your XAMPP `htdocs` directory (e.g. `C:\xampp\htdocs\lightyeartech-library`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) and create a database named `lightyeartech_library` (`utf8mb4_unicode_ci`).
4. Copy `.env.example` to `.env` and verify your database credentials:
   ```ini
   APP_ENV=local
   APP_DEBUG=true
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=lightyeartech_library
   DB_USERNAME=root
   DB_PASSWORD=
   ```
5. Open your browser to `http://localhost/lightyeartech-library/install` (or `http://localhost:8000/install` if serving `public/` via `php -S localhost:8000 -t public`).
6. Review the environment checks, enter your first **Super Administrator** details, and click **Install Database & Create Admin**.
   - Alternatively, import `database/schema.sql` in phpMyAdmin and run `php database/migrate.php`, then visit `/install` to create the first admin.

---

## Production: Hostinger VPS (Docker)

The live site (https://library.lightyears.tech) runs as the Docker Manager project `library` on the Hostinger VPS, behind Traefik, which handles HTTPS.

1. A push to `main` runs `.github/workflows/docker-image.yml`. It builds the `Dockerfile` and publishes `ghcr.io/messe19/lightech:latest`.
2. The VPS project uses `docker-compose.yml`. It pulls that image (`pull_policy: always`). Nothing is built on the server.
3. To go live, update the `library` project (Docker Manager → library → Update, or the Hostinger API `vps_docker_update`).

The database, uploaded documents and covers live in the `library_storage` volume, so they survive every update. `.env` exists only on the VPS and is never committed.

## Hosts where you can't change the document root

1. Upload the **contents** of the project folder into the web root (e.g. `htdocs/` or `public_html/`). Keep the folders `app`, `config`, `database`, `public`, `routes` and `storage`, and the root `.htaccess`. The root `.htaccess` forwards requests into `public/` and blocks the private folders. It also works from a sub-folder.
2. Create a MySQL database. Copy `.env.example` to `.env` and fill in the database host, name, user and password. Set `APP_ENV=production` and `APP_DEBUG=false`.
3. Visit `https://yourdomain/install` to create the tables and the first Super Administrator.
4. Check your host's upload limit (`upload_max_filesize` / `post_max_size`). Then set **Site settings → Max upload size** to match.

## cPanel Shared Hosting Deployment Instructions

1. **Upload Files**: Upload all project folders (`app`, `config`, `database`, `public`, `routes`, `storage`, `.htaccess`, `.env.example`) to your domain root (e.g., `/home/username/public_html/` or `/home/username/lightyeartech-library/`).
   - **Recommended**: Point your domain's Document Root in cPanel to the `public/` subdirectory. If your host requires `public_html` as the root, the included root `.htaccess` automatically blocks direct access to `app/`, `config/`, `database/`, `storage/`, and `.env` while forwarding traffic to `public/`.
2. **Create MySQL Database**: In cPanel -> **MySQL Databases**, create a database, create a MySQL user with a strong password, and grant **ALL PRIVILEGES**.
3. **Configure `.env`**: Rename `.env.example` to `.env`, set `APP_ENV=production`, `APP_DEBUG=false`, a random 64-character `APP_KEY`, `APP_URL=https://yourdomain.com`, and your cPanel MySQL credentials.
4. **Permissions**: Ensure `storage/`, `storage/resources/`, `storage/thumbnails/`, `storage/cache/`, and `storage/logs/` are writable (`755`).
5. **Run Installer**: Visit `https://yourdomain.com/install` to initialize tables, seed categories, and create the first Super Administrator. Once created, `/install` automatically locks.
6. **PHP Settings**: In cPanel **Select PHP Version** / **MultiPHP INI Editor**, verify PHP `8.2+`, `fileinfo`, `pdo_mysql`, `mbstring`, and increase `upload_max_filesize` / `post_max_size` (e.g. `64M`).

---

## Database Backup and Restoration

### Backup (MySQL CLI or cPanel)
```bash
mysqldump -u DB_USER -p --single-transaction --routines --triggers lightyeartech_library > backup_$(date +%F).sql
```
Also back up the `storage/resources/` and `storage/thumbnails/` directories so database records and stored files stay synchronized.

### Restore
```bash
mysql -u DB_USER -p lightyeartech_library < backup_YYYY-MM-DD.sql
```
Then restore `storage/resources/` and `storage/thumbnails/` to the same server paths.

---

## Administrator User Guide

1. **Sign In**: Navigate to `/admin/login` and enter your administrator credentials.
2. **Manage Categories**: Use **Examination Boards**, **Educational Levels**, **Subjects**, and **Resource Types** in the sidebar to add or edit curriculum taxonomies.
3. **Upload Resources**:
   - **Single Upload** (`/admin/upload`): Drag and drop a document; syllabus codes, years, exam sessions, and paper numbers are automatically extracted from Cambridge/ZIMSEC filenames for review. Confirm distribution rights before publishing.
   - **Bulk Upload** (`/admin/bulk-upload`): Select multiple files at once, review per-file detected metadata, and publish in batch.
4. **Link Related Papers**: While uploading or editing a resource, link Question Papers to their corresponding Marking Schemes or Examiner Reports.
5. **Requests & Reports**: Review visitor resource requests in **Resource Requests** and broken-link/copyright reports in **Reports**.
6. **Branding & Limits**: Update site name, slogan, contact details, announcement banner, max upload size, and allowed extensions in **Website Settings**.

---

## Running Automated Tests

```bash
php tests/run_tests.php
```
This runs the full automated verification suite covering database migrations, category CRUD, authentication & rate limiting, CSRF protection, file upload validation (including rejecting dangerous PHP/double-extension payloads), SHA-256 duplicate detection, search & filtering, PDF preview without download count inflation, HTTP Range downloads, soft delete/restore, resource requests/reports, and live HTTP endpoint integration checks.

---

# LightYears LMS

The LightYears school learning platform lives alongside the library in this repository.

| Folder | What it is |
|---|---|
| `moodle/public/local/lightyears` | The LightYears Moodle plugin: portals (teacher, student, family, director, academy), AI features, Course Studio bridge and native course sync |
| `course-studio` | LightYears Course Studio: course, assessment and lesson authoring (Node + React), deployed at studio.lightyears.tech |
| `schools` | School content and resources |
| `deploy` | Deployment scripts and server configuration |

Moodle core is not in this repository. Install Moodle 5.0 and place the plugin in `local/lightyears`.
Secrets (AI keys, the studio shared secret) live only on the server and in Moodle settings, never in Git.
