<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## FRAME specialty verification

Project engineering and business references are in [../docs/frame-sources/](../docs/frame-sources/).

Run `php artisan migrate` against the intended database after confirming the target and taking the usual deployment backup. Migration `2026_12_04_000001` adds specialty and criteria references, draft data, expiry and revocation dates, private attachment metadata, and append-only submission and review history. Legacy rows retain their original contents and have no specialty. They cannot grant eligibility or be submitted or decided through the legacy API.

On a loopback `local` database with real evidence disabled, `php artisan verification:publish-criteria --local-demo` idempotently publishes synthetic criteria for one existing catalog specialty. It does not activate accounts or assign reviews.

After approval of a specialty's criteria, publish a new version with `php artisan verification:publish-criteria path/to/criteria.json`. The configuration accepts `specialty_id` from the content-type catalog, `version`, `synthetic`, optional `validity_days`, a `fields` checklist, an `evidence` checklist of objects with `key`, `label`, and `required`, and optional named `skills`. Versions are immutable through the command. Blank expiry policy leaves approved requests without a configured end date. The migration publishes no criteria.

Use only synthetic criteria and files in local or testing environments. Real evidence collection defaults to disabled. Enable it only after D-011 approves the storage, access, processing, and retention policy. Uploaded evidence uses the private local disk. Submitted snapshots retain references to replaced evidence for assigned review. Production approvals exclude synthetic criteria. D-003 still needs decisions on reviewer delegation and assignment, renewals, appeals, approved evidence policy, and how operational notifications are delivered.

Editors use `/api/v1/verification-center` and its `/applications` routes. A single application can be resumed per editor and specialty. Saves use a revision number. Submission records the application, versioned criteria and evidence in an immutable snapshot. Active administrators claim pending requests through `/api/v1/staff/verification-center` before viewing evidence or recording a decision. Approval and revocation affect future restricted actions.

## FRAME profile media

Profile and cover images accept JPEG, PNG, and WebP up to 5 MB. Portfolio uploads accept those images and MP4 or WebM up to 20 MB. Portfolio files and images use a separate storage namespace and are served through owner or public-profile authorization. New portfolio items created by the editor UI are private until the editor selects public visibility. Verification evidence remains on its original private routes.

For local uploads, configure PHP's `upload_tmp_dir` to a writable directory and keep startup diagnostics out of HTTP responses. PHP's upload and POST limits must accommodate the application's limits.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
