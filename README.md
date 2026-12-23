# Meknes Distribution

Desktop application to manage client files: the client, the products, the supporting documents and the location of the farm. It was built in 2024 by a team of two during an internship.

It has two parts: a Laravel API and a desktop interface made with Tauri and React.

![Welcome screen of the desktop application](docs/screenshots/welcome-screen.webp)

> **Project status:** internship project, not maintained as a product. The sample data created by the seeders is for development only. Do not use this repository with real client data without the work listed in [Known limits](#known-limits).

## Features

- **Client files:** create, update, archive and restore files that group a client, products and an address
- **Documents:** upload files to a client file, rename them, delete them, and download one file or the whole set as a ZIP archive
- **Clients, products, suppliers and categories:** lists and forms to manage them
- **Users and roles:** `admin` and `sub-admin`. Only an `admin` can assign a role.
- **Statistics:** number of files and products, with charts
- **E-mails:** send a message to selected addresses and keep a history
- **Authentication:** login with an access token

## Architecture

```mermaid
flowchart LR
    subgraph Desktop["Desktop application (app/)"]
        UI["React interface<br/>built with Vite"] --- Shell["Tauri window"]
    end
    UI -->|"HTTP, JSON, access token"| API["Laravel API (app_server/)<br/>port 8000"]
    API --> DB[("MySQL")]
    API --> Files["File storage<br/>client documents"]
```

- **`app/`**: React pages and components, routed with React Router. Tauri wraps them in a desktop window.
- **`app_server/`**: Laravel API. Every route needs a Laravel Passport token, except login and the connection check. Roles come from Spatie Permission and documents from Spatie Media Library.
- **`docs/`**: project plan (in French) and UML diagrams.

| API group | Purpose |
| --- | --- |
| `/api/login`, `/api/logout`, `/api/isConnected` | Session |
| `/api/clientFiles` | Client files, uploads and downloads |
| `/api/clients`, `/api/products`, `/api/suppliers` | Main records |
| `/api/categories`, `/api/subCategories` | Product categories |
| `/api/users` | Accounts and roles |
| `/api/stats`, `/api/mails`, `/api/archives` | Statistics, e-mails and archive |

Diagrams: [class diagram](docs/uml/ClassDiagram.png) and [use case diagram](docs/uml/UseCaseDiagram.png). They show the initial design, so the code differs in places.

## Tech stack

- **Backend:** PHP 8.1 or later, Laravel 10, Laravel Passport, Spatie Permission, Spatie Media Library, MySQL
- **Frontend:** React 18, Vite 5, Material UI, Tailwind CSS, TanStack Query, Chart.js
- **Desktop:** Tauri 1 (Rust)

## Installation

You need PHP 8.1 or later with Composer, MySQL, Node.js 18 or later, and the [Tauri 1 prerequisites](https://v1.tauri.app/v1/guides/getting-started/prerequisites), which include Rust.

```bash
git clone https://github.com/Benfill/Meknes_Distribution.git
cd Meknes_Distribution
```

### 1. API

```bash
cd app_server
composer install
cp .env.example .env
php artisan key:generate
```

Create a MySQL database and set `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in `.env`. Then:

```bash
php artisan migrate --seed
php artisan passport:keys
php artisan passport:client --personal
php artisan storage:link
php artisan serve
```

The API listens on <http://127.0.0.1:8000>. The seeders create sample data and a local demo account, `admin@gmail.com` with the password `password`. Change or remove it before any deployment.

To send e-mails, also fill in the `MAIL_` settings in `.env`.

### 2. Desktop application

In a second terminal, from the root of the repository:

```bash
cd app
npm install
npm run tauri dev
```

The address of the API is set in `app/.env`. On Linux, read the first point below before you start.

## Known limits

- **Linux and other case-sensitive systems:** the interface does not build as it is, because `router.jsx` imports page folders with a capital letter (`../pages/Home`) while the folders are in lower case (`pages/home`).
- **Roles:** the API checks the `admin` role only when a role is assigned. Other routes accept any logged-in user.
- **Documents:** uploaded files go to Laravel's public disk by default. They need private storage before any real use.
- **Map:** a map component exists in `app/src/components/stats/Maps.jsx`, but no page uses it. It needs your own Google Maps key.
- **Tests:** only Laravel's two example tests exist.

## Team

- **Mohammed El Bachiri** (@MohammedElBachiri): frontend developer, Tauri and React interface
- **Anass Benfillous** ([@Benfill](https://github.com/Benfill)): backend developer, Laravel API, with contributions to the React interface

These roles come from the project plan and the commit history.

## Contact

Questions and suggestions: [benfianass@gmail.com](mailto:benfianass@gmail.com). To report a security problem, see [SECURITY.md](SECURITY.md).
