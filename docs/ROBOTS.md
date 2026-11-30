# Robots header control

Tell search engines not to index a page (`noindex`) or not to follow its links (`nofollow`), per URL, from the module that owns the page. Synapse sends the result as an `X-Robots-Tag` response header.

The header works for any response (HTML, PDFs, feeds, downloads) and needs no change to a theme or layout. It does not replace `robots.txt`, which keeps controlling what crawlers fetch at all; a page blocked there is never fetched, so a `noindex` on it would never be seen.

It's opt-in. A project with no rules sends no header and behaves exactly as before.

**It only runs in production.** The middleware does nothing unless `APP_ENV` is `production`: local, testing and staging responses carry no `X-Robots-Tag`, whatever the rules and `robots()` say. Rules are still loaded and validated everywhere, so `synapps:module:validate` and the logged warnings behave the same in every environment. The consequence is that a staging site is indexable unless something else protects it (basic auth, an IP allowlist, or a `Disallow: /` in its own `robots.txt`).

## Declaring rules

A module lists its rules in the optional `robots` key of `module.json`. Each rule has **one matcher** and **at least one directive**:

```json
"robots": [
  { "url":   "/search",        "noindex": true },
  { "path":  "/tag/*",         "noindex": true, "nofollow": true },
  { "route": "cms.download.*", "noindex": true },
  { "regex": "^/draft/\\d+$",  "noindex": true }
]
```

Run `php artisan synapps:config` after editing `module.json`.

| Matcher | Matches | Notes |
|---|---|---|
| `url` | one exact path | Starts with `/`. A trailing slash and the query string are ignored, so `/search` matches `/search/` and `/search?q=a`. |
| `path` | a wildcard pattern | Starts with `/`. `*` matches any characters, slashes included, so `/tag/*` matches `/tag/php` and `/tag/php/page/2` but not `/tag`. Use `/*/tag/*` for a locale prefix. |
| `route` | a route name or a wildcard on route names | Preferred for backend pages: the backend URL and route-name prefixes are configurable, so match by name instead of writing a prefix (`*.dummy.item.*`). A request without a named route never matches. |
| `regex` | a regular expression | See below. |

All matchers look at the same string: the **decoded** request path with a leading `/` (`/` for the home page).

### Regular expressions

A `regex` is PCRE written **without delimiters**, matched against the path. Synapse adds the delimiters and the `u` (UTF-8) flag, so a pattern can contain slashes and hashes without escaping.

- There are **no implicit anchors**: `draft` matches `/blog/draft/x`. Write `^` and `$` when you mean the whole path (`^/tag/\d+$`).
- A pattern longer than 200 characters, or one that doesn't compile, is reported by `synapps:module:validate` and skipped at runtime.
- Patterns are written by module developers, so catastrophic backtracking is a bug in the pattern. If PCRE gives up on a request (for example an invalid UTF-8 path), that rule counts as a match (a restriction that can't be checked still applies) and is logged once.

### Directives

`noindex` and `nofollow`, each `true`. A rule that sets neither is invalid.

## Dynamic rules

When only the page knows (a CMS item that carries its own `noindex` flag), mark the current request while it renders:

```php
public function mount(string $slug): void
{
    $page = CmsPage::where('slug', $slug)->firstOrFail();

    if ($page->noindex) {
        robots()->noindex();
    }

    if ($page->nofollow) {
        robots()->nofollow();
    }
}
```

`robots()` returns a request-scoped object, so nothing leaks into the next request under Octane. It must be called before the response leaves the request: in a controller, a Livewire `mount()` or a view composer all work. It can only add restrictions.

## How rules combine

Every matching rule and the runtime flags are merged, and **the most restrictive result wins**: if any of them says `noindex`, the page is `noindex`, and the same for `nofollow`. There is deliberately no way to re-allow indexing, so a broad rule can't be silently undone by another module.

## The header

- One `X-Robots-Tag`, for example `noindex, nofollow`, on every response (any method or status, redirects included), added after the route has resolved.
- **No match, no header.**
- If the response already carries an `X-Robots-Tag`:
  - A value for one crawler (`googlebot: noindex`) is left untouched.
  - Our directives extend the first value without a crawler prefix; a new header is added only if there is none.
  - A `none` already present counts as both `noindex` and `nofollow`.
  - Values that start with `unavailable_after:`, `max-snippet:`, `max-image-preview:` or `max-video-preview:` are directives with parameters, not crawler names, so they are extended too.

Check it from a shell (against the production site; other environments send nothing):

```bash
curl -sI https://example.test/tag/php | grep -i x-robots-tag
```

## Validation

`php artisan synapps:module:validate` reports, as warnings (never errors, so a robots mistake can't block `synapps:discover`):

- a rule with no matcher, or with more than one;
- a rule that sets neither `noindex` nor `nofollow` to `true`, or a directive that isn't `true`/`false`;
- a `url` or `path` that doesn't start with `/`;
- a `regex` that is too long or doesn't compile;
- an unknown key, or a rule that isn't an object.

At runtime an invalid rule is skipped and logged once per process. The safe failure is that the page stays indexable, which is why the validator is where the author learns about it.

## What it doesn't do

- No `<meta name="robots">` tag. The header is honoured by Google and Bing for both directives.
- No defaults. Marking backend and login pages `noindex, nofollow` is up to synapps-auth, and per-item flags for CMS content are up to synmod-cms; both build on this.
