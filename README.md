# Veltrox Projects

Your team logs in, uploads a project folder and gets a link such as `veltroxprojects.com/piyush-club-badminton`.
Built with Laravel 12, React (Inertia), Aceternity UI and Neon (PostgreSQL).

| Folder | What is inside |
|---|---|
| `app/Services` | Folder check, upload in pieces, publishing, live links |
| `resources/js/pages` | The screens |
| `resources/js/components/ui` | Aceternity UI components in Veltrox colours |
| `storage/sites` | Uploaded projects. **Back this up**, Neon does not have these files |
| `deploy/nginx.conf` | Web server settings for the VPS |

## 1. Try it on this PC

1. Double-click `setup.bat` and type your name, email and a password. This makes the first admin.
2. Double-click `start.bat`. The team login opens at http://localhost:8000

The PC uses its own small test database, so tests here never touch the live projects.

## 2. Create the Neon database

1. In Neon, create a project. Choose the region **nearest to your VPS**.
2. Set the maximum compute size to 0.25 CU and keep "scale to zero" on.
3. Press **Connect**, turn **Connection pooling off**, and copy the connection string.

The connection string contains the database password. It goes only in `.env` on the VPS, never in GitHub.

## 3. Put it on the VPS, next to other projects

These steps only add new things. Do not run `apt upgrade`, and do not edit or restart anything that belongs to another project.

### Look first

```bash
sudo ss -ltnp | grep -E ':(80|443) '
ls /run/php
```

- The first command must show `nginx`. If it shows something else (`docker-proxy`, `apache2`, `caddy`), **stop**: these steps are for Nginx, and a second web server would break the other projects.
- The second command shows your PHP version. You need 8.2 or newer. The steps below use **8.3**, so change that number if yours is different.

Keep a copy of the web server settings:

```bash
sudo cp -a /etc/nginx /root/nginx-backup
```

### DNS

Point `veltroxprojects.com`, `www` and `admin` to the VPS address with A records.

### Programs

```bash
sudo apt update
sudo apt install --no-upgrade php8.3-fpm php8.3-cli php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl composer unzip git certbot python3-certbot-nginx
```

Read the list before you answer `Y`. It must say **0 upgraded** and **0 to remove**. If not, answer `N`.

### Files from GitHub

A private repository needs a key that can only read this one repository:

```bash
sudo ssh-keygen -t ed25519 -N "" -f /root/.ssh/veltrox_deploy
sudo cat /root/.ssh/veltrox_deploy.pub
```

Copy the line it shows to GitHub: repository **Settings**, **Deploy keys**, **Add deploy key**. Leave "Allow write access" off. Then:

```bash
sudo git clone -c core.sshCommand="ssh -i /root/.ssh/veltrox_deploy -o IdentitiesOnly=yes" git@github.com:dhavalpatel76125/veltrox-project-360-view.git /var/www/veltrox-projects
```

### Settings

```bash
cd /var/www/veltrox-projects
sudo composer install --no-dev --optimize-autoloader
sudo cp .env.example .env
sudo php artisan key:generate
sudo nano .env
```

Change these lines in `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://admin.veltroxprojects.com
PROJECTS_URL=https://veltroxprojects.com
SESSION_SECURE_COOKIE=true
DB_URL="your Neon connection string"
```

Then:

```bash
sudo mkdir -p storage/sites/live
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chown root:www-data .env
sudo chmod 640 .env
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan team:admin
sudo -u www-data php artisan optimize
```

### Web server

```bash
sudo cp deploy/nginx.conf /etc/nginx/sites-available/veltrox-projects
sudo ln -s /etc/nginx/sites-available/veltrox-projects /etc/nginx/sites-enabled/veltrox-projects
sudo nginx -t
```

Only if it says **test is successful**:

```bash
sudo systemctl reload nginx
sudo certbot --nginx -d veltroxprojects.com -d www.veltroxprojects.com -d admin.veltroxprojects.com
```

If the test fails, take Veltrox out again. The other projects keep running:

```bash
sudo rm /etc/nginx/sites-enabled/veltrox-projects
```

### Automatic updates

The VPS looks at GitHub every 5 minutes. When there is new code on `main`, it installs it by itself. Set it up once:

```bash
cd /var/www/veltrox-projects
sudo git pull
sudo install -m 755 deploy/veltrox-update.sh /usr/local/bin/veltrox-update
sudo install -m 644 deploy/veltrox-update.cron /etc/cron.d/veltrox-update
sudo veltrox-update now
```

From then on: on this PC run `npm run build`, then commit and push. That is all.

- `sudo veltrox-update now` updates right away. `sudo tail -30 /var/log/veltrox-update.log` shows what happened.
- The team login pauses for a moment during an update. Client links stay online.
- If an update fails, the previous code comes back. Changes to the database stay, so test those on this PC first.
- It waits while someone is uploading a folder, and it does nothing if files of the project were changed on the VPS.
- Turn it off with `sudo rm /etc/cron.d/veltrox-update`.
- Whoever can push to this repository can change the website. Use two-factor login on GitHub.

Three things are never updated by themselves: `.env`, the Nginx file, and the update script. After a change of `.env`, run `sudo -u www-data php8.3 artisan optimize`. After a change of the script, run the two `install` lines again.

### Database on the VPS, copy in Neon

Neon is far away, so the site is much faster with its database on the VPS (one SQLite file, `storage/app/veltrox.sqlite`). Neon then gets a full copy every 12 hours. Switch once:

```bash
sudo bash /var/www/veltrox-projects/deploy/use-vps-database.sh
```

- Copy to Neon right now: `sudo -u www-data php8.3 artisan neon:backup`. What happened so far: `tail /var/www/veltrox-projects/storage/logs/neon-backup.log`.
- Get the data back from Neon, for example on a new VPS: `sudo -u www-data php8.3 artisan neon:restore`. On a server that already has data add `--replace`.
- Neon holds members, projects and versions, **not the uploaded folders**. Those are only in `storage/sites`, so also turn on VPS backups in hPanel.
- After the switch do not change data in the Neon console: the next copy replaces it.

## Good to know

- On the VPS always run `artisan` as `www-data`, because files made by root cannot be changed by the website.
- The last 5 versions of each project are kept (`KEEP_VERSIONS`). The biggest folder is 500 MB (`MAX_UPLOAD_MB`).
- File types that may go online are listed in `config/veltrox.php`.
- Forgot the admin password? Run `php artisan team:admin` with the same email.
- The VPS is case-sensitive: `Photo.JPG` in the HTML does not find `photo.jpg` in the folder.
- Tests: `php artisan test`. Screens after a change: `npm run build`. The result in `public/build` is in Git on purpose, so the VPS does not need Node.
