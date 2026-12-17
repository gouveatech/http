# Standalone web example

This small application uses synthetic in-memory data and no database. It uses the package in the repository's Composer installation and resolves GouveaTech Core as the public Composer dependency recorded in the lock file.

## Run with PHP's development server

From the repository root:

```bash
composer install
php -S 127.0.0.1:8080 -t examples/web/public examples/web/public/index.php
```

Open <http://127.0.0.1:8080/>. The PHP server is for local development only; use the production web server configuration appropriate to your deployment.

## Endpoints

```text
GET  /                         HTML welcome page
GET  /hello/{name}             HTML greeting; slug constrained and escaped
GET  /api/health               JSON health, application name, request ID
GET  /api/products/{id}        JSON product and request metadata
POST /api/products             JSON input validation and in-memory creation
```

Example requests:

```bash
curl http://127.0.0.1:8080/api/health
curl http://127.0.0.1:8080/api/products/1
curl -i -H 'Content-Type: application/json' \
  -d '{"name":"Test resin","price_cents":950}' \
  http://127.0.0.1:8080/api/products
```

`ProductController` is an explicitly registered Core container service. `ProductCatalog` is an application singleton containing only synthetic sample data for the current request. The front controller creates a new application and catalog for each request, so a product created by POST is not available to a later GET. `DemoRequestContext` is Core-scoped; the middleware resolves it once per request and adds its ID as a request attribute. The configuration repository supplies the application name. Invalid product bodies return `422`; unknown product IDs return `404`; unexpected errors use the production-safe `500` response.

All example data is synthetic and non-persistent. No database or real customer data is used.

## Apache option

When a local Apache instance is available, set its document root to `examples/web/public`, enable `mod_rewrite`, and allow the included `.htaccess` rules. The front controller handles all non-file paths. Deployment under a URL subdirectory is not supported; configure `public` as the document root. Do not point a public production site at this synthetic demonstration.
