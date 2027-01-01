<img src="public/assets/images/logo.svg" alt="" width="96">

# s3rval

**Manage your S3 files, effortlessly.**

s3rval is a simple web interface for managing files in S3-compatible object storage. It is a standalone PHP application without a database: everything you see is read directly from your storage.

## Features
- Browse folders, search by the start of a name, and page through large folders; the chosen page size is remembered
- Switch between a list and a grid with image previews and icons per file type
- Upload several files at once with progress per file; large files are sent in parts
- Create and delete folders, and rename, download and delete files
- Make files public or private, and copy the public URL
- Works in one bucket, either limited to one prefix so other files stay out of reach, or with the whole bucket
- One admin login with a limit on failed attempts
- Light and dark theme, usable on phones
- Runs at a domain root or in a subdirectory

New files are private by default, and uploads and renames do not replace a file that already exists.

## Requirements
- PHP 8.2+ with the `simplexml`, `mbstring` and `curl` extensions
- S3-compatible storage with an access key
- Apache with `mod_rewrite` and `AllowOverride All` (or equivalent server configuration)
- HTTPS if the application is reachable from the internet
- Composer and Node.js only when installing from source

## Install from a release
The release zip already contains `vendor/` and the built assets, so the server needs neither Composer nor Node.js.

1. Extract the zip outside the web root.
2. Point the web server to its `public/` directory only. See [Apache](#apache), or [Shared hosting](#shared-hosting) if you cannot change the document root.
3. Copy `.env.example` to `.env` and fill it in. See [Configuration](#configuration).
4. Make `storage/cache` and `storage/logs` writable by PHP.

To update, extract the new version to a new directory, copy your `.env` and any logo you added to `public/assets/images`, then switch the web server to it.

## Install from source
1. Run `composer install`.
2. Run `npm install` and `npm run build` (or the same with `pnpm`).
3. Continue with step 2 of [Install from a release](#install-from-a-release).

## Apache
Never expose `.env`, `vendor/` or the application source: only `public/` may be reachable.

In a subdirectory, with `APP_URL = "https://example.com/s3rval"`:

```apache
Alias /s3rval /var/www/s3rval/public

<Directory /var/www/s3rval/public>
    AllowOverride All
    Require all granted
</Directory>
```

On its own domain, use `DocumentRoot /var/www/s3rval/public` instead of the `Alias`.

## Shared hosting
If your hosting panel (e.g. DirectAdmin or cPanel) lets you set the document root, point it to `s3rval/public` and change nothing else. If it is fixed to `public_html`, keep the application next to it:

```text
s3.example.com/
├── public_html/      contents of public/
│   ├── assets/
│   ├── .htaccess
│   ├── .user.ini
│   └── index.php
└── s3rval/           everything else
    ├── .env
    ├── app/
    ├── vendor/
    └── ...
```

1. Extract the release zip next to `public_html`, not inside it. The zip already contains the `s3rval/` directory.
2. Move the contents of `s3rval/public/` to `public_html/`, including the hidden files `.htaccess` and `.user.ini`.
3. In `public_html/index.php`, change

   ```php
   $root = dirname(__DIR__);
   ```

   to

   ```php
   $root = dirname(__DIR__) . '/s3rval';
   ```

4. Select PHP 8.2 or newer in the panel and enable SSL for the domain.
5. Continue with step 3 of [Install from a release](#install-from-a-release), with `APP_URL = "https://s3.example.com"`.

If you see "Dependencies are missing", `index.php` cannot find `s3rval/vendor/autoload.php`. Check the change in step 3, that the files are not in `s3rval/s3rval/`, and that `open_basedir` allows access to the `s3rval/` directory.

When updating, repeat steps 2 and 3, because the new `index.php` does not contain the change. Where this README mentions `public/`, use `public_html/`.

## Configuration
All settings are in `.env`.

| Setting | Description |
|---|---|
| `APP_ENV` | Name of the environment, `production` or `local`. It does not change how the application behaves |
| `APP_URL` | Full address of the application, including the subdirectory |
| `APP_TIMEZONE` | Time zone for dates, e.g. `Asia/Jakarta` |
| `APP_DEBUG` | Shows error details in the browser. Keep `false` in production |
| `SITE_*` | Name, tagline, logo, favicon and footer texts. `SITE_LOGO` and `SITE_FAVICON` take a path under `public/` or a full URL; empty uses the s3rval logo |
| `AUTH_USERNAME`, `AUTH_PASSWORD_HASH` | The admin login. See below for the hash |
| `S3_ACCESS_KEY`, `S3_SECRET_KEY`, `S3_REGION`, `S3_BUCKET` | Access to your storage |
| `S3_ENDPOINT` | API address of the storage provider |
| `S3_USE_PATH_STYLE_ENDPOINT` | `true` for most S3-compatible providers |
| `S3_PREFIX` | `"uploads"` limits s3rval to that folder. `""` manages the whole bucket, so every existing file can be viewed, renamed and deleted. The line itself cannot be left out |
| `S3_USE_ACL` | Set to `false` if the provider does not support ACLs. Access can then not be changed in s3rval |
| `S3_PUBLIC_URL` | Address where public files are opened. This is not the same as `S3_ENDPOINT` |
| `UPLOAD_MAX_MB` | Largest file size in MB. See [Upload size](#upload-size) |

Create the password hash with this command and put the result in `AUTH_PASSWORD_HASH`, inside the quotes:

```bash
php -r 'echo password_hash(readline("Password: "), PASSWORD_DEFAULT), PHP_EOL;'
```

If a setting is missing or wrong, the application lists what to fix instead of starting. After signing in, open **Connection** to test the storage provider. Errors are logged in `storage/logs/app.log`.

### Public and private files
s3rval sets the ACL of a file and reads it back before reporting success. A bucket policy can still make a file with a private ACL public, so check the policy at your provider as well.

### Image previews
The grid view loads images straight from `S3_ENDPOINT` with signed URLs that work for 1 hour, also for private files. Anyone who gets such a URL can open that image until it expires.

s3rval does not create small thumbnails: the original files are loaded, each when it is scrolled into view. This uses traffic at your provider. Images over 10 MB and other files show an icon.

### Upload size
`UPLOAD_MAX_MB` sets the largest file. Files over 16 MB are sent in parts, so PHP's own limits do not have to match the file size. They only have to allow parts of at least 5 MB: `public/.user.ini` (PHP-FPM, CGI) and `public/.htaccess` (mod_php) set 20 MB. If the upload window still shows a small limit such as 2 MB, raise `upload_max_filesize` and `post_max_size` in `php.ini` or your hosting panel. With nginx, also set `client_max_body_size 21m`.

An upload that fails or is closed halfway is cancelled. If the connection is lost, its parts can stay in storage without being listed. A lifecycle rule that aborts incomplete multipart uploads, e.g. after 7 days, cleans them up if your provider supports it.

## Limitations
- Folders cannot be renamed, and files cannot be moved to another folder.
- Deleted files cannot be restored by s3rval.
- Search covers the current folder and matches the start of names, because S3 only searches by prefix.
- Files with unsupported names, such as `a//b`, are not listed. The page shows how many were skipped.

## Development

### Run without Apache
Set `APP_URL = "http://localhost:8080"` in `.env` (without a subdirectory), then run:

```bash
php -d upload_max_filesize=20M -d post_max_size=21M -S localhost:8080 -t public
```

This server does not read `.user.ini` or `.htaccess`, so the limits are set in the command.

### Assets
Node.js is only needed to build the assets with Tailwind CSS and esbuild, not on the production server.

- Production: `npm run build`
- While developing, in two terminals: `npm run watch:css` and `npm run watch:js`

### Tests
Does not contact the storage provider:

```bash
php tests/run.php
```

### Preview the interface
Shows the pages with sample data, without S3 or a login (development only):

```bash
php -S localhost:8080 -t public tests/preview.php
```

### Build a release
Builds the assets, installs the production dependencies in a temporary directory and creates `dist/s3rval-1.0.0.zip`. Your own `.env` and logs are not included.

```bash
bin/release.sh 1.0.0
```

The technical contract of the project is in [TECHNICAL-SPECIFICATION.md](TECHNICAL-SPECIFICATION.md).

## Credits

| Project | License | Used for |
|---|---|---|
| [Tailmind](https://github.com/fauzanmy/tailmind) 0.2.0 | MIT | Interface template: styles and scripts |
| [Roboto](https://github.com/googlefonts/roboto-classic), from [Fontsource](https://fontsource.org/fonts/roboto) | SIL OFL 1.1 | Font, self-hosted in `public/assets/fonts/roboto` |
| [Bootstrap Icons](https://icons.getbootstrap.com) | MIT | Icons, as an SVG sprite |
| [Tailwind CSS](https://tailwindcss.com) | MIT | Styles (build only) |
| [esbuild](https://esbuild.github.io) | MIT | JavaScript bundling (build only) |
| [AWS SDK for PHP](https://github.com/aws/aws-sdk-php) | Apache 2.0 | Communication with the storage |
| [PHP dotenv](https://github.com/vlucas/phpdotenv) | BSD 3-Clause | Reading `.env` |

The font and the parts taken from Tailmind are included in this repository, so they do not have to be installed separately. License texts are in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).

## License
[MIT](LICENSE) © 2026 Fauzan My
