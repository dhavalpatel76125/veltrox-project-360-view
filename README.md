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

### Update later

On this PC run `npm run build`, then commit and push. On the VPS:

```bash
cd /var/www/veltrox-projects
sudo git pull
sudo composer install --no-dev --optimize-autoloader
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
```

After every change of `.env`, run the last line again.

## Good to know

- The last 5 versions of each project are kept (`KEEP_VERSIONS`). The biggest folder is 500 MB (`MAX_UPLOAD_MB`).
- File types that may go online are listed in `config/veltrox.php`.
- Forgot the admin password? Run `php artisan team:admin` with the same email.
- The VPS is case-sensitive: `Photo.JPG` in the HTML does not find `photo.jpg` in the folder.
- Tests: `php artisan test`. Screens after a change: `npm run build`. The result in `public/build` is in Git on purpose, so the VPS does not need Node.
