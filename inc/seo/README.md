# Argon Native SEO

Argon's native SEO module replaces the front-end features this site previously used from Rank Math without recreating Rank Math's analytics, scoring, redirect, WooCommerce, or indexing dashboards.

## Runtime behavior

- Loaded from `functions.php` through `inc/seo/bootstrap.php`.
- Automatically remains dormant while `RANK_MATH_VERSION` is defined or the Rank Math bootstrap class is loaded.
- Keeps its settings and content fields available while dormant so a site can configure the native module before switching.
- Does not delete or automatically import Rank Math options or metadata.

## Front-end output

- Context-aware document titles and Chinese pagination suffixes.
- Unique descriptions for home, singular content, taxonomies, archives, searches, and pagination.
- Canonical URLs plus archive `prev` and `next` links.
- `wp_robots` policies, including noindex for searches, 404s, protected content, and configured archives.
- One Open Graph group and one Twitter Card group.
- JSON-LD graphs for `WebSite`, `Person`/`Organization`, `WebPage`/`CollectionPage`, `BlogPosting`, `BreadcrumbList`, and `ImageObject`.
- WordPress Core sitemaps restricted to post, page, and shuoshuo providers.

## Sitemap compatibility

These existing Rank Math-style routes are backed by WordPress Core's sitemap renderer:

- `/sitemap_index.xml`
- `/post-sitemap.xml`
- `/page-sitemap.xml`
- `/shuoshuo-sitemap.xml`

The Core `/wp-sitemap.xml` route remains valid. Password-protected and native-noindex posts are excluded. User and taxonomy providers are omitted to preserve the site's established three-provider sitemap shape.

## Administration

Use **Appearance → Argon SEO** for global settings. Posts, pages, shuoshuo entries, categories, and tags receive content-level fields for:

- SEO title and description;
- canonical URL;
- index policy;
- social title, description, and image.

Existing Rank Math title and description values are displayed read-only in the post editor for manual review. They are never imported automatically because historical attacker code could write Rank Math metadata keys.

## Test

With the synthetic local WordPress fixture running on `127.0.0.1:8765`:

```powershell
php .\tests\seo\audit-local-site.php http://127.0.0.1:8765
```

The audit checks titles, descriptions, canonical URLs, robots, social metadata, JSON-LD, heading levels, protected-content handling, old and Core sitemap routes, robots.txt, and normal/Googlebot/Bingbot output parity.

## Production transition

1. Configure native settings while Rank Math remains active.
2. Deploy and validate the updated theme; native front-end output stays dormant.
3. Back up the site and disable Rank Math in the same maintenance window.
4. Purge WordPress, PHP, and CDN caches.
5. Validate HTML metadata, schema, robots.txt, and all sitemap routes.
6. Re-enable Rank Math to roll back; the native module automatically becomes dormant again.
