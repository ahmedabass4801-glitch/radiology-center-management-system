# Radiology Center Management System

A local, offline management system for a small radiology / MRI center: patient bookings, exam queue, payments and daily cash report. Built with plain PHP and PostgreSQL, no frameworks and no Composer.

## ملخص بالعربي

نظام محلي (بدون إنترنت) لإدارة مركز أشعة ورنين: حجوزات المرضى، دور الفحوصات، المدفوعات، واليومية. يعمل على شبكة LAN بين جهازين: **الاستقبال** و**غرفة الرنين**. السيرفر على جهاز غرفة الرنين (PHP + PostgreSQL)، وجهاز الاستقبال يفتح المتصفح فقط. الدليل الكامل بالعربي: [`docs/USER_GUIDE_AR.md`](docs/USER_GUIDE_AR.md).

## Features

- Two pages only: **Reception** (`index.html`) and **MRI room** (`mri.html`).
- Reception: new booking (name, age, phone, exam), today's bookings, patient search and visit history, unpaid balances, daily cash report.
- MRI room: current exam card, queue with expected time, start / finish / no-show, re-scan.
- Live sync between both screens through a small dependency-free WebSocket server.
- Payments ledger with refunds on cancellation; daily total comes from payments only.
- Exam catalog and prices in one file (`config/catalog.php`), loaded with `bin/sync_catalog.php`.
- Hourly verified backups (`pg_dump` + `pg_restore --list`) and a restore script.
- Automatic cleanup of bookings older than 30 days (configurable; unpaid ones are kept).
- Works on old browsers (Chrome 109 / Firefox ESR 115 on Windows 7). JavaScript is ES5 on purpose.
- Optional portable mode to run from a USB drive for testing.

## Tech stack

- PHP 8.2 or 8.3 with `pdo_pgsql` and `pgsql`
- PostgreSQL 16
- Vanilla HTML / CSS / JavaScript (ES5)
- WebSocket server written in PHP
- Windows `.bat` scripts for run, install tasks and backup (Ubuntu works for testing)

## Folder map

```
.
├── config/               Settings and data you edit
│   ├── config.php        DB, ports, backup paths, timezone
│   └── catalog.php       Exam list and prices
├── database/             SQL scripts
│   ├── create_db.sql     Creates DB user and database
│   ├── schema.sql        Tables and indexes
│   └── clear_data.sql    Deletes patient data, keeps the exam catalog
├── bin/                  Command-line PHP scripts
│   ├── ws_server.php     WebSocket server for live updates
│   ├── sync_catalog.php  Loads config/catalog.php into the database
│   ├── backup.php        Backup with verification and rotation
│   ├── restore.php       Restore from a .dump file
│   └── portable_prepare.php   Portable mode: creates php.ini
├── public/               The only folder served to the browser
│   ├── index.html        Reception page
│   ├── mri.html          MRI room page
│   ├── api.php           Backend (all DB reads/writes)
│   └── reception.js, mri.js, common.js, style.css
├── scripts/              Windows .bat and Linux .sh helpers
│   ├── run_server.bat, stop_server.bat, _web.bat, _ws.bat, startup.bat
│   ├── install_tasks.bat One-time: firewall rules, auto-start, hourly backup (run as admin)
│   ├── setup_db.bat      Create the DB on Windows
│   ├── reset_db.bat, reset_db.sh, clear_data.bat   Reset or wipe data (destructive)
│   ├── backup.bat        Run a backup now
│   └── portable_*.bat    USB portable mode
├── docs/                 USER_GUIDE_AR.md and screenshots/
└── .env.example          Example environment variables
```

## Screenshots

**Reception and booking**

![Reception and booking](docs/screenshots/reception.jpg)

**Unpaid appointments**

![Unpaid appointments](docs/screenshots/unpaid.jpg)

**MRI room queue**

![MRI room queue](docs/screenshots/mri-room.jpg)

## Install

### 1. Requirements

- PostgreSQL 16
- PHP 8.2 or 8.3 with `pdo_pgsql` and `pgsql` enabled (`php -m | grep -i pgsql`)

### 2. Set the database password

The repository ships with the placeholder `CHANGE_ME_DB_PASSWORD`. Choose a real password and set it in:

- `database/create_db.sql`
- `scripts/setup_db.bat` (Windows) or the `PGPASSWORD` line in `scripts/reset_db.sh` (Linux)
- `config/config.php`, or set the environment variable `CLINIC_DB_PASS` (see `.env.example`). The app does not read a `.env` file itself; export the variable or edit `config/config.php`.

Also edit `PG_BIN` and `BACKUP_TARGETS` in `config/config.php` for your machine.

### 3a. Ubuntu (testing)

```bash
sudo apt install php-cli php-pgsql postgresql
sudo systemctl start postgresql
sudo -u postgres psql -f database/create_db.sql
PGPASSWORD=your_password psql -h 127.0.0.1 -U clinic_app -d clinic -f database/schema.sql
CLINIC_DB_PASS=your_password php bin/sync_catalog.php
```

### 3b. Windows 10 (production)

1. Install PostgreSQL 16 and PHP in `C:\php` (enable `pdo_pgsql` and `pgsql` in `php.ini`).
2. Copy the project to `C:\clinic`.
3. Run `scripts\setup_db.bat` (asks for the `postgres` password).
4. Right-click `scripts\install_tasks.bat`, Run as administrator (opens ports 8080 and 8081, sets auto-start, hourly backup).
5. Run `scripts\run_server.bat`.
6. Give the machine a static IP, e.g. `192.168.1.10`.

## Start the server

Linux, two terminals from the project folder:

```bash
php -S 0.0.0.0:8080 -t public
php bin/ws_server.php
```

Windows: `scripts\run_server.bat` (stop with `scripts\stop_server.bat`).

Open:

- Reception: `http://localhost:8080/`
- MRI room: `http://localhost:8080/mri.html`
- From another PC on the LAN: `http://<server-ip>:8080/`

Do not expose ports 8080 or 8081 to the internet. There is no login by design; the network is assumed to be local and trusted.

## Customize exams and prices

Edit `config/catalog.php`, then run `php bin/sync_catalog.php`. Each row is `[name, specialty, price, minutes]`.

## Backup and restore

`bin/backup.php` runs hourly after `scripts/install_tasks.bat`. Restore with `php bin/restore.php path/to/file.dump`. Details in the Arabic guide.

## Notes on this repository

- No patient data, logs, backups or real passwords are included. The database starts empty; only the exam catalog is loaded.
- The `.bat` files and Windows auto-start were written for a real Windows 10 + Windows 7 setup. The Ubuntu path was tested with PHP 8.3 and PostgreSQL 16.

## About

Built by Ahmed Abass as a custom system for a radiology center, delivered and installed on the client's machines.
