# Security policy

## Supported versions

This is an internship project from 2024. It has no published releases and no version receives regular security updates. Fixes, if any, are made on the `main` branch.

## Reporting a vulnerability

Please do not open a public issue for a security problem. Write to [benfianass@gmail.com](mailto:benfianass@gmail.com) with:

- the part concerned (`app` or `app_server`) and the file or route
- the steps to reproduce the problem
- what an attacker could do with it

Do not include real client data or real passwords in your message. There is no guaranteed response time.

## Before you deploy this code

- Create your own keys with `php artisan key:generate` and `php artisan passport:keys`, and never commit the `.env` file.
- Remove the demo account created by the seeders.
- Set `APP_DEBUG=false`.
- Store client documents on a private disk and add role checks to the API routes. See "Known limits" in the [README](README.md).
- Restrict any Google Maps key to your own application.
