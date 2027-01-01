# s3rval — Technical Specification

**Revision:** 5  
**Status:** Draft  
**Project:** s3rval — Manage your S3 files, effortlessly

## 1. Overview

s3rval is a simple web application for managing object storage that is compatible with the S3 API.

The application manages objects within **one bucket** set in `.env`, limited to one prefix or, if the prefix is empty, covering the whole bucket. This includes listing, uploading, downloading, deleting and renaming objects, and setting public and private access.

Creating, deleting or switching buckets through the interface is out of scope.

s3rval is designed as a lightweight, simple, standalone application that does not depend on a database.

## 2. Architectural Principles

The main principles for developing s3rval:

- No database.
- No database installation or schema migration.
- Communicates directly with S3-compatible storage through its API.
- Uses an `.env` file for application configuration.
- Uses stream-based operations to handle files.
- Does not depend on Emun internal services.
- Can be installed independently in a variety of server environments.

### 2.1 Standalone and Stateless Application

s3rval must be able to run on its own in any environment that provides Apache and PHP with the required version and extensions.

Deployment targets include:

1. **Localhost** — for using and managing object storage from a local computer.
2. **Shared hosting** — as long as the hosting provider supports the application's PHP requirements and dependencies.
3. **VPS or dedicated server** — with Apache and PHP configured as needed.
4. **Internal server** — for example a campus or office network server.

Because it does not use a database, the application does not need:

- A database server.
- Database connection configuration.
- Database migration.
- Database backup and restore.
- Synchronisation of application data through a database.

Object information is obtained directly from the S3-compatible storage. s3rval does not store a copy of the object list as permanent data in a database.

### 2.2 Server Requirements

Deployment requirements:

- Apache HTTP Server.
- PHP with a version and extensions supported by the application's dependencies.
- The required Composer dependencies.
- HTTPS for deployments that are accessible over a public network.
- The document root pointed to the `public` directory when the application uses a front controller structure.

The application must not require users to provide a database just to run s3rval.

Node.js and npm are only used at build time, for the Tailwind CSS CLI (CSS) and esbuild (JavaScript). Neither is required on the production server.

Build output and `vendor/` are not stored in Git. For servers without Node or Composer, such as some shared hosting, a release package is provided that already contains `vendor/`, `app.css` and `app.js`.

The release package is created in `dist/` with `bin/release.sh VERSION`. Only files named in the script are included, so `.env` and logs are not carried along. The AWS SDK is trimmed to the S3 service through `extra` in `composer.json`.

### 2.3 Public Directory and Frontend Assets

The `public/` directory is the only application directory that the web server may expose.

The Apache DocumentRoot or Alias must point to the `public/` directory, not to the project root.

Exception for shared hosting where the document root is fixed to `public_html/`: the contents of `public/` may be placed in `public_html/`, with the rest of the application in a directory next to it, outside the web root. Only `$root` in the deployed copy of `index.php` is then changed to point to the application directory; `public/index.php` in the repository stays unchanged. `.env`, `vendor/` and the application source must never be placed inside `public_html/`.

Structure of the public directory:

```text
public/
├── index.php
├── .htaccess
├── .user.ini
└── assets/
    ├── css/
    │   └── app.css
    ├── js/
    │   ├── app.js
    │   └── theme.js
    ├── fonts/
    │   └── roboto/
    ├── icons/
    │   └── icons.svg
    └── images/
```

Rules:

- `index.php` is the front controller and entry point of the application.
- `.htaccess` handles URL rewriting to the front controller.
- `assets/css/app.css` is the application CSS compiled by Tailwind CSS.
- `assets/js/app.js` is the application JavaScript bundled by esbuild from `resources/js/app.js`.
- `assets/js/theme.js` sets the theme before the page is displayed. It is a separate file, not inline, so that the `Content-Security-Policy` stays strict.
- `assets/fonts/` contains the self-hosted Roboto font, together with its license.
- `assets/icons/icons.svg` is the SVG Sprite file that contains the Bootstrap Icons collection.
- `assets/images/` is used to store the application's static image assets.
- The application must run at a domain root as well as in a subdirectory. Application paths are derived from `APP_URL` and must not be hard-coded in views, JavaScript or `.htaccess`.
- Object keys are sent in the query string or request body, not as URL path segments.

### 2.3.1 Bootstrap Icons SVG Sprite

The application's interface icons use **Bootstrap Icons** with the SVG Sprite approach.

The sprite file is located at:

```text
public/assets/icons/icons.svg
```

Implementation rules:

1. Use the official Bootstrap Icons collection.
2. Store icons in a single SVG Sprite file using `<symbol>` elements.
3. Each icon has a symbol ID that follows its Bootstrap Icons name.
4. Icons are referenced with the SVG `<use>` element.
5. Icon components can be reused across all pages of the application.
6. The size, colour and appearance of icons can be controlled through CSS.
7. Avoid storing repeated copies of the same SVG markup in every view.
8. Use only the icons that the application's interface needs, so that the sprite stays small.

Example usage:

```html
<svg class="icon" aria-hidden="true">
    <use href="/s3rval/assets/icons/icons.svg#house"></use>
</svg>
```

The sprite URL must use the application's base URL so that it keeps working when s3rval is installed in a subdirectory, for example `/s3rval`.

Use and distribution of Bootstrap Icons must follow the official license of the Bootstrap Icons project.

### 2.3.2 User Interface

The interface uses the Tailmind template (MIT). Only the CSS and JavaScript that are needed are copied to `resources/`.

- It has a dashboard layout: sidebar, header and main panel. The main page contains the file browser, without a statistics page.
- Pages: login, file list and file details.
- The file list can be shown as a list or as a grid (see 9.1).
- Upload, new folder, rename, delete and access changes use modals. Delete and access changes always ask for a confirmation that names the object. The upload modal is not closed by a click outside it; only by a close button or Escape.
- The primary colour is `#CEA563`, from the base colour of a serval's coat. Neutrals and status colours are matched to its warm tone. Because this gold is too light for text on white, link text uses the darker `link` token and labels on gold use `on-primary`.
- Colours are only changed through the tokens in `resources/css/theme/semantic.css`. The dark and light themes follow the system and can be switched by the user.
- Interface text is in English.
- There are no inline scripts or styles in views.

### 2.4 Authentication and Security

Even though it does not use a database, s3rval must still provide application authentication.

For public deployments, access to the bucket and object management interface must not be open without authentication.

The authentication implementation must stay simple and must not make a database a requirement. Authentication credentials and secret configuration must be stored securely on the server side.

Rules:

1. One admin account, configured through `AUTH_USERNAME` and `AUTH_PASSWORD_HASH`.
2. `AUTH_PASSWORD_HASH` contains the output of `password_hash()`. The actual password is never stored. If the value is empty or is not a hash, the application refuses to run.
3. The session ID is regenerated after login. The session cookie uses `HttpOnly`, `SameSite=Lax`, and `Secure` when `APP_URL` uses HTTPS.
4. All requests that change data, including login and logout, use POST and a CSRF token.
5. Failed login attempts are limited per IP address. The counters are stored as files in `storage/cache` with file locking. The IP is taken from `REMOTE_ADDR`; the `X-Forwarded-For` header is not trusted, so behind a reverse proxy all users share one counter unless the web server restores the original IP. The limit is 5 attempts per 15 minutes, and IPv6 is counted per /64.
6. A session ends after 2 hours of inactivity, or when the username or password in `.env` is changed.
7. All routes require login unless marked as public.

## 3. Application Configuration (.env)

All deployment configuration uses an `.env` file located in the application root.

The application uses `vlucas/phpdotenv` or a similar library to read this configuration.

The `.env` file is the primary source of configuration and must not be committed to the Git repository.

### 3.1 General Application Settings

General application configuration:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=http://localhost/s3rval
APP_TIMEZONE=Asia/Jakarta
```

| Variable | Description |
|---|---|
| `APP_ENV` | Application environment, for example local or production |
| `APP_DEBUG` | Enables or disables debug mode |
| `APP_URL` | Base URL of the application |
| `APP_TIMEZONE` | Time zone of the application |

### 3.2 Website Identity and Branding

s3rval must provide the website identity settings commonly found in web applications.

These settings are used on the login page, header, main page and footer.

```dotenv
SITE_NAME="s3rval"
SITE_TAGLINE="Manage your S3 files, effortlessly"
SITE_DESCRIPTION="A simple web interface to manage S3-compatible object storage."

SITE_LOGO=
SITE_FAVICON=

SITE_FOOTER_TEXT="Manage your S3 files, effortlessly"
SITE_COPYRIGHT="Copyright © {year} s3rval. All rights reserved."
SITE_FOOTER_CREDIT=
```

| Variable | Description |
|---|---|
| `SITE_NAME` | Name of the website or application |
| `SITE_TAGLINE` | Tagline or slogan of the website |
| `SITE_DESCRIPTION` | Short description of the website |
| `SITE_LOGO` | Path under `public/` or full URL of the logo, optional |
| `SITE_FAVICON` | Path under `public/` or full URL of the favicon, optional |
| `SITE_FOOTER_TEXT` | Additional information in the footer |
| `SITE_COPYRIGHT` | Copyright text |
| `SITE_FOOTER_CREDIT` | Additional credit or attribution |

Rules:

- The website name is displayed as the main identity of the application.
- The tagline can be displayed below the website name or on the login page.
- The website description can be used as the metadata description.
- The logo and favicon are optional. If empty, `assets/images/logo.svg` is used.
- The footer must support copyright information and additional text.
- `{year}` in `SITE_COPYRIGHT` can be replaced automatically with the current year.
- Empty configuration values must be handled safely, without leaving distracting blank areas in the interface.

Branding settings must not affect the core object storage management functions.

### 3.3 S3 Configuration

Example connection configuration:

```dotenv
S3_ACCESS_KEY="xxxxxx"
S3_SECRET_KEY="xxxxxxx"
S3_REGION="us-east-1"
S3_BUCKET="example-bucket"
S3_ENDPOINT="https://s3.example.com"
S3_USE_PATH_STYLE_ENDPOINT=true
S3_PREFIX="s3rval"
S3_USE_ACL=true
S3_PUBLIC_URL="https://files.example.com"
```

| Variable | Description |
|---|---|
| `S3_ACCESS_KEY` | Access key for S3 authentication |
| `S3_SECRET_KEY` | Secret key for S3 authentication |
| `S3_REGION` | Object storage region |
| `S3_BUCKET` | Name of the bucket to use |
| `S3_ENDPOINT` | API endpoint of the S3-compatible storage |
| `S3_USE_PATH_STYLE_ENDPOINT` | Uses a path-style endpoint |
| `S3_PREFIX` | Prefix that limits which objects the application manages. Must be set; an empty value means the whole bucket |
| `S3_USE_ACL` | Enables or disables ACL operations |
| `S3_PUBLIC_URL` | Base URL for public access to objects |

### 3.4 Authentication and Upload Configuration

```dotenv
AUTH_USERNAME=admin
AUTH_PASSWORD_HASH=
UPLOAD_MAX_MB=2048
```

| Variable | Description |
|---|---|
| `AUTH_USERNAME` | Admin username |
| `AUTH_PASSWORD_HASH` | Password hash from `password_hash()` |
| `UPLOAD_MAX_MB` | Largest file size that may be uploaded, in MB |

### 3.5 Environment File Requirements

The repository must provide:

- `.env.example` as the configuration template.
- `.env` as the actual deployment configuration.
- `.gitignore` to exclude `.env` and other secret files.

Security requirements:

1. The `.env` file must not be accessible through a browser or public URL.
2. The secret key must not be displayed on application pages.
3. The application must validate required configuration when it runs.
4. If required configuration is missing, display an informative error message without leaking credentials.
5. The application does not need to provide a web page for editing `.env` in the initial stage.

## 4. S3 Endpoint and Public URL

`S3_ENDPOINT` and `S3_PUBLIC_URL` have different functions.

- `S3_ENDPOINT` is used for API communication with the object storage.
- `S3_PUBLIC_URL` is used to build the public HTTP URLs of objects.

Example:

```text
S3_ENDPOINT=https://s3.example.com
S3_PUBLIC_URL=https://files.example.com
```

A public URL is built by joining `S3_PUBLIC_URL` and the object key, which is encoded per segment without removing the `/` separators.

Custom domain configuration must be supported by the object storage provider and DNS. Using a bucket name that is the same as the domain does not automatically allow that domain to access the objects.

## 5. Object Prefix

All object operations must be limited to `S3_PREFIX`.

Example:

```text
S3_PREFIX=s3rval
```

The object keys managed by the application are under:

```text
s3rval/
```

The application must not access or modify objects outside the configured prefix.

Rules:

1. `S3_PREFIX` must be set. If it is set to an empty value (`S3_PREFIX=""`), the application manages the whole bucket. If the variable is missing, the application refuses to run, so that a forgotten setting never opens the whole bucket.
2. A non-empty prefix is always matched with a trailing `/`, so `s3rval/` does not let `s3rval-other/` through.
3. The browser only sends keys relative to the prefix. Full keys are built and validated in one place, `ObjectKey`.
4. A key is rejected if it contains control characters, invalid UTF-8, or empty, `.` or `..` segments, or if it exceeds 1024 bytes. A trailing slash is only accepted for folders.

## 6. Object Visibility

### 6.1 Default Upload Visibility

All uploaded objects are **Private** by default.

The purpose is to prevent newly uploaded files from being publicly accessible without explicit action from the user.

### 6.2 Public and Private Actions

Each object provides actions that match its access status:

- `Make Public` — makes the object public.
- `Make Private` — makes the object private.

`ListObjectsV2` does not return ACLs. The object list therefore does not show access status and does not request the ACL of each object. The status is checked and displayed on the details page.

The status displayed is the ACL status: Public, Private, Custom or Unknown. A Private ACL must not be presented as a guarantee that the object cannot be accessed publicly (see 6.4).

Public URLs are only displayed for objects that have been successfully made public.

Private objects are downloaded through a short-lived temporary signed URL created after authentication, with `Content-Disposition: attachment`. The URL is valid for 5 minutes for starting the download, and contains the access key ID but not the secret key. Files are not streamed through PHP, and object contents are never rendered on the application's origin.

Image previews in the grid view (see 9.1) use a separate signed URL without `Content-Disposition`, valid for 1 hour because images load only when scrolled to. They are created after authentication, only for images on the page being displayed, and only used in `<img>`, so the browser loads them from the provider's origin. Anyone who has the URL can open that image until it expires. A preview does not say whether an object is public.

The `Copy URL` button is available in the file list and file details, before the Download button. When clicked, `GET /files/url?key=` checks the object's status:

- Public ACL: the URL from `S3_PUBLIC_URL` is returned and copied.
- Any other ACL, or one that cannot be read: the URL is not returned, and the user is told why.
- `S3_USE_ACL=false`: the URL is returned with a message that its public access has not been verified.
- `S3_PUBLIC_URL` empty: the URL is not returned, and the user is told that the value has not been set.

### 6.3 ACL Configuration

ACL operations are controlled by configuration:

```dotenv
S3_USE_ACL=true
```

If enabled, the application may try to use ACLs to set object access.

- Public: `public-read`.
- Private: `private`.

If `S3_USE_ACL=false`, the application must not send ACL operations to the provider.

If the provider does not support ACLs or returns an error such as `AccessControlListNotSupported`, the application must display the failure clearly. The interface must not state that a change succeeded if the provider has not confirmed that the operation succeeded.

After changing an ACL, the application reads it back. If the ACL cannot be read, the user is told that the result is not yet confirmed. Files with Custom or Unknown status can only be made private; their custom rules are replaced.

### 6.4 Provider Compatibility

ACL support must not be assumed just because a provider is compatible with the S3 API.

The effective access of an object can be affected by:

- Object ACL.
- Bucket policy.
- Public access configuration.
- The provider's security policies.

A `private` ACL does not automatically revoke public permissions granted by a bucket policy.

The implementation must therefore take the provider's configuration into account and test actual access. If the provider does not support ACLs, changing visibility requires another mechanism that the provider does support.

## 7. Object Operations

The main operations that must be available:

- List objects.
- Upload object.
- Download object.
- Delete object.
- Rename object.
- View object details.
- Make Public.
- Make Private.

Uploads are sent through PHP and then streamed from a temporary file to S3, with progress per file. The failure of one file does not stop the others. If `S3_USE_ACL=true`, new objects are sent with a `private` ACL; if `false`, no ACL is sent.

- Files up to the size of one part are sent in a single request.
- Larger files are split by the browser and sent in parts using S3 multipart upload. The part size is 16 MB, or the PHP limit if that is smaller.
- S3 requires parts of at least 5 MB and allows at most 10,000 parts. If the PHP limit is below 5 MB, uploading in parts is not available and the file limit equals the PHP limit.
- The file size limit is `UPLOAD_MAX_MB`, and it is displayed before uploading. Requests that exceed `post_max_size` must produce a clear message.
- `public/.user.ini` and `public/.htaccess` set the PHP limits to 20 MB per file and 21 MB per request.
- Parts that fail because of the network or the provider are tried at most three times.
- Before the parts are joined, the list of parts is read from the provider and their total size is compared with the file size. Data from the browser is not trusted.
- An upload that fails, or whose page is closed, is cancelled so that its parts do not use up quota. The cancellation may not arrive, for example when the connection is lost, so a lifecycle rule at the provider is still recommended.

Uploads do not overwrite existing objects. The existence of the destination is checked first; this check is not atomic.

The S3 client sets `request_checksum_calculation` and `response_checksum_validation` to `when_required` because some S3-compatible providers reject the default checksums of the AWS SDK.

File operations must use a stream approach where possible, to avoid reading whole files into memory.

### 7.1 Rename

S3 does not provide a direct rename operation.

A rename is performed by:

1. Copying the object to the destination key.
2. Making sure the destination object was created successfully.
3. Deleting the source object after successful verification.

Rules:

- A rename is refused if the destination key already exists.
- `CopyObject` does not copy the ACL. If `S3_USE_ACL=true`, the source ACL is read before the copy, applied to the destination, then verified before the source is deleted.
- If the source ACL cannot be read or is Custom, the rename is cancelled before the copy.
- If verification fails, the source is not deleted and the user is told that a copy may exist at the destination.
- Verification compares object sizes, not ETags.
- Objects over 512 MB use multipart copy. If it fails, the parts already copied are cleaned up.
- Object metadata is copied as well; tags are not guaranteed to be included in a multipart copy.
- Renaming folders is out of scope for v1.

Do not assume that an ETag is always the MD5 or SHA256 of the object's contents.

### 7.2 Delete

Object deletion must be limited to the application's prefix.

Deleting a virtual folder must handle all objects under that folder's prefix. The process runs in stages, with at most 1000 objects per request, until finished. Partial failures must be reported, and a folder is not declared deleted while objects remain. The main folder, which is the prefix or the bucket root, cannot be deleted.

Each request from the browser deletes one stage, so large folders do not run into PHP's time limit. A folder is only declared deleted after the final listing finds no objects. If the page is closed partway through, objects already deleted are not restored and the deletion can be repeated.

`DeleteObjects` is sent with `Content-MD5`, because some providers require it.

## 8. Folder Management

A folder in S3 is a virtual prefix, not a physical directory.

To display the folder structure, use the `Delimiter=/` parameter in listing operations.

An empty folder can be represented by a marker object, for example:

```text
images/new-folder/
```

Deleting a folder means deleting the objects under that folder's prefix.

## 9. Object Listing and Pagination

Use `ListObjectsV2` to retrieve the object list.

Important parameters:

- `Prefix`
- `Delimiter`
- `ContinuationToken`
- `NextContinuationToken`
- `IsTruncated`
- `Contents`
- `CommonPrefixes`

Pagination must use the provider's cursor/token, not SQL-style offsets.

Recommended number of objects per page:

- 25 objects.
- 50 objects.
- 100 objects.

The default is 25. The chosen size is remembered in a browser cookie for one year, so it stays after a refresh, in other folders and after logging in again. Values other than these sizes are ignored.

S3 only provides a token for the next page. To support Previous, the token history is stored in the session per folder, search and page size, for at most the last 10 listings. If a token is missing or rejected by the provider, the user returns to the first page.

Objects whose names do not pass the rules in section 5, for example `a//b`, are not displayed. The user is told how many there are.

S3 does not provide global SQL-like sorting across all objects. Sorting can be applied to the page being displayed. The initial search is limited to the current folder and matches the start of names, because S3 only provides searching by prefix.

### 9.1 List and Grid View

The file list can be displayed as a list (the default) or a grid. Both show the same page of the same listing and offer the same actions. The choice is remembered in a browser cookie for one year, like the page size. Unknown values are ignored.

In the grid:

- JPG, PNG, GIF, WebP, AVIF and SVG files of at most 10 MB show the image itself, through a signed URL (see 6.2).
- Other files, larger images and images that cannot be loaded show an icon for their type, based on the file name extension.
- The original files are loaded, with `loading="lazy"`. Thumbnails are not generated.
- Creating the URLs does not send requests to the provider.

## 10. Application Architecture

```text
app/
├── Core/          App, Config, Router, Request, Response, View, Session,
│                  HttpException
├── Middleware/    AuthMiddleware
├── Controllers/   AuthController, ConnectionController, FileController,
│                  FolderController
├── Services/      AuthService, LoginThrottle, UrlService
│   └── S3/        ObjectKey, S3Service, StorageException,
│                  S3BrowserService, S3ObjectService,
│                  S3UploadService, S3FolderService
└── Helpers/       helpers.php
```

| Class | Responsibility |
|---|---|
| `App` | Request flow, error handling and security headers |
| `Config` | Configuration validation |
| `Session` | Session, flash messages and CSRF token |
| `AuthService` | Login, logout and session checks |
| `LoginThrottle` | Limiting login attempts |
| `UrlService` | Public URLs of objects |
| `ObjectKey` | Key validation and enforcement of `S3_PREFIX` |
| `S3Service` | The only caller of the S3 client, including translation of provider errors |
| `StorageException` | Provider errors with messages that are safe to display |
| `S3BrowserService` | Listing and pagination |
| `S3ObjectService` | Details, download, image previews, rename, delete and ACL |
| `S3UploadService` | File upload |
| `S3FolderService` | Virtual folder operations |

Rules:

- The file browser is the main page. There is no separate statistics page, because bucket statistics require listing all objects.
- The Connection page tests the connection by reading at most one object under the prefix, without changing the storage. The access key is not displayed.
- Error details are logged in `storage/logs/app.log`, without credentials.
- No interfaces or provider abstractions before there is a real need.
- Image processing is out of scope for v1, including generating thumbnails.
- Classes are created when their feature is being built, not as empty skeletons.

## 11. Security Requirements

- The secret key must not be sent to the browser.
- The `.env` file must not be publicly accessible.
- All output is escaped, and the application sends the `Content-Security-Policy` and `X-Content-Type-Options` headers and forbids framing.
- `img-src` in the `Content-Security-Policy` only allows the storage provider's origin on grid pages that contain image previews. No other directive allows that origin.
- All object management operations must pass through application authentication.
- Object keys must be validated before use.
- Operations must be limited to `S3_PREFIX`.
- Uploads must apply file validation and size limits according to the server configuration.
- Error messages must not leak secrets or sensitive information.
- Visibility changes must show a result based on the provider's response, not merely on a successful click.

## 12. Development Phases

1. **Foundation** — configuration validation, router, session, CSRF, login, layout and provider connection test.
2. **Listing and download** — folder navigation, pagination, object details, signed URLs.
3. **Upload, folders and delete** — including staged folder deletion.
4. **Rename and ACL** — including preserving the ACL on rename.
5. **Large uploads and release** — multipart upload and a ready-to-install release package.

Each phase comes with tests and documentation updates.

## 13. Acceptance Criteria

The implementation is considered to meet the specification if:

1. The application can run without a database.
2. The application can be installed in an Apache and PHP environment that meets the requirements.
3. The application and S3 can be configured through `.env`.
4. The repository provides `.env.example` and excludes `.env` from Git.
5. The website identity can be configured through `.env`, including name, tagline, description, logo, favicon and footer information.
6. The application can automatically display the copyright with the current year.
7. The application only manages objects under the configured prefix, or the whole bucket if the prefix is set to an empty value.
8. Object listing supports token-based pagination.
9. Uploads produce private objects by default.
10. Users can make objects public or private if the provider supports the mechanism.
11. The application does not report an access change as successful if the provider fails.
12. Public URLs use `S3_PUBLIC_URL`, not the API endpoint.
13. Private objects are not displayed as public URLs.
14. Rename and delete work safely.
15. S3 credentials are not exposed to the browser.
16. The application can run on localhost, shared hosting that meets the requirements, a VPS or an internal server without needing a database.
17. The `public/` directory is the only application directory exposed by the web server.
18. Bootstrap Icons are used through the SVG Sprite at `public/assets/icons/icons.svg`.
19. Icons can be referenced with `<use>` pointing to SVG symbols, and support installing the application in a subdirectory.
20. The application refuses to run if `S3_PREFIX` is missing.
21. Rename preserves the object's ACL status and does not overwrite existing objects.
22. The release package can run without Node.js and Composer on the server.
23. The grid view shows image previews, including of private objects, without making them public or streaming them through PHP.
