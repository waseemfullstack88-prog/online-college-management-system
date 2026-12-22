# Online College Management System (OCMS)

A full-stack campus administration, admissions, academic, examination, and library portal built with **Laravel 13** (REST API + Sanctum + FPDF/FPDI) and **React 19 + Vite + Tailwind CSS v4**.

## Core Modules

- **Public College Website**: Home, About, Admissions overview, Departments, Faculty directory, Notices & Events, Photo Gallery, and Contact pages.
- **Online Admissions & Merit Engine**: Multi-step application wizard, document verification queue, automated merit list generation, fee challan PDF generation & verification, and automatic student enrollment with roll-number allocation.
- **Academic & Timetable Management**: Program levels, departments, subjects, academic sessions, section assignment, and clash-free timetable builder.
- **Classroom & Assessment Portal**: Lecture uploads with progress tracking, classwork assignments/submissions, attendance sheets, and assessment marks.
- **Examinations & Controller of Examinations**: Exam scheduling, room allocations, question paper generation, and roll-number slips.
- **Library, Assets & Staff**: Book catalog, issue/return requests, asset tracking, staff directory, committees, and granular RBAC permissions.

## Tech Stack

- **Backend**: PHP 8.3+, Laravel 13, Laravel Sanctum, FPDF / FPDI
- **Frontend**: React 19, Vite 8, Tailwind CSS 4, React Router 7, Axios
- **Database**: MySQL / MariaDB

## Setup

### 1. Database & Backend (`server/`)
```bash
mysql -u root -p < database/schema.sql
cd server
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --force
php artisan db:seed
php artisan serve
```

### 2. Frontend (`client/`)
```bash
cd client
npm install
npm run dev
```

Default seeded accounts (change in production):
- **Admin**: `admin@college.example.com` / `password`
- **Principal**: `principal@college.example.com` / `password`
