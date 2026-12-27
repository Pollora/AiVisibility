<p align="center">
  <a href="https://pollora.dev">
    <img src="https://raw.githubusercontent.com/Pollora/.github/main/brand/banners/AiVisibility.png" width="100%" alt="AI Visibility: make a WordPress site legible to AI engines">
  </a>
</p>

<p align="center">
  <a href="https://packagist.org/packages/pollora/ai-visibility"><img src="https://img.shields.io/packagist/v/pollora/ai-visibility" alt="Latest Stable Version"></a>
  <a href="https://packagist.org/packages/pollora/ai-visibility"><img src="https://img.shields.io/packagist/dt/pollora/ai-visibility" alt="Total Downloads"></a>
  <a href="https://github.com/Pollora/AiVisibility/actions/workflows/ci.yml"><img src="https://github.com/Pollora/AiVisibility/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/Pollora/AiVisibility" alt="License"></a>
</p>

AI Visibility is a WordPress plugin that makes a site legible to AI engines: LLMs, AI search and AI agents. The site already publishes HTML for browsers and a sitemap for search crawlers; this plugin adds the formats the newer readers want: a structured index at `/llms.txt`, a Markdown twin of every page, explicit crawler permissions in `robots.txt`, and machine-readable identity files under `/.well-known/`.

## Installation

Download the zip from [the latest release][releases] and install it through
`Plugins → Add New → Upload Plugin`, or with Composer:

```bash
composer require pollora/ai-visibility
```

The package declares `"type": "wordpress-plugin"`, so with
[composer/installers](https://github.com/composer/installers) present in the
consuming project it lands in `wp-content/plugins/` rather than in `vendor/`.
That one is the project's to declare, not this package's to pull in: requiring
it here would put a Composer *plugin* into the tree.

Then visit `Settings → AI Visibility`.

The generators, the endpoints, the `robots.txt` directives, the discovery files and the abilities live in the library [`pollora/ai-visibility-core`](https://github.com/Pollora/ai-visibility-core), which the plugin requires. The plugin adds the administration screen, the WP-CLI command and the uninstaller, and runs the library under the names it has always used, so a site that upgrades from 1.x keeps its settings and its generated files.

### Using the library without the plugin

A Bedrock or Pollora project that wants the files without an administration screen can require the library alone and register it from a must-use plugin or a service provider; see [its README](https://github.com/Pollora/ai-visibility-core#readme).

### Requirements

- PHP 8.3 or newer
- WordPress 6.7 or newer
- Pretty permalinks (`Settings → Permalinks`, anything but "Plain")

[releases]: https://github.com/Pollora/AiVisibility/releases/latest

## What it publishes

| URL | What it is |
|---|---|
| `/llms.txt` | Index of the site following the [llmstxt.org](https://llmstxt.org) specification: title, description, and a linked list of pages with summaries |
| `/llms-full.txt` | Every tracked page's full content as one Markdown document |
| `/any-page.md` | The Markdown representation of a single page — also reachable as `/any-page/?format=md` |
| `/index.md` | The static front page, when there is one |
| `/.well-known/ai.txt` | Declared AI usage permissions and pointers to the files above |
| `/.well-known/identity.json` | schema.org `Organization` description of the site |
| `/robots.txt` | Gains explicit `Allow` and `Disallow` blocks per AI crawler |

`/.well-known/` paths are blocked outright by some nginx configurations (the
default `location ~ /\.` rule). The discovery files are therefore also served
from `/ai-discovery/ai.txt` and `/ai-discovery/identity.json`.

On a WooCommerce store (11.4 or later), `/llms.txt` ends with what WooCommerce tells
AI agents: the public store APIs and the policy pages. WooCommerce serves that text
itself only when no plugin publishes the file. To leave it out, return an empty
string from its `woocommerce_llms_txt_agentic_section` filter.

Every HTML page advertises its Markdown twin, both in the head and in the
headers, so a client that does not know the URL convention can still find it:

```html
<link rel="alternate" type="text/markdown" href="https://example.com/page.md">
```

```http
Link: <https://example.com/page.md>; rel="alternate"; type="text/markdown"
```

## What it never publishes

Content that is not public stays that way. Password-protected posts, drafts and
anything an SEO plugin has marked `noindex` are excluded from `llms.txt` and
`llms-full.txt`, answer `404` at their `.md` URL, and are not advertised as
having a Markdown alternate.

## Languages

The admin screen and every user-facing message are translatable. Shipped
translations: French (fr_FR), German (de_DE), Italian (it_IT), Spanish (es_ES),
Brazilian Portuguese (pt_BR), Dutch (nl_NL).
WordPress loads the right one automatically from the site's own language
setting; nothing to configure. Untranslated locales fall back to English.

## Configuration

Everything is optional; the defaults publish `post` and `page`, allow the
mainstream AI search crawlers, and block the two best-known training-only ones.

| Setting | Default | Notes |
|---|---|---|
| Post types | `post`, `page` | Any public post type can be added |
| Posts per type | 50 | Capped at 200 |
| Site description | empty | Falls back to the WordPress tagline |
| Allowed crawlers | GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, Claude-User, PerplexityBot, Perplexity-User, Google-Extended, Amazonbot | |
| Blocked crawlers | CCBot, Bytespider | |

Files are regenerated automatically when a tracked post is saved, debounced by
60 seconds so a burst of edits costs one pass.

## SEO plugin integration

Descriptions and `noindex` flags are read from whichever of these is installed,
in this order: The SEO Framework, Yoast SEO, Rank Math, SEOPress. With none
installed, the excerpt is used, falling back to the first 30 words.

## WP-CLI

```bash
wp ai-visibility generate all              # regenerate every file
wp ai-visibility generate llms-txt         # just one
wp ai-visibility generate llms-txt --dry-run   # print it, write nothing
wp ai-visibility status                    # what exists, how big, how old
```

A failed write is an error with a non-zero exit code, not a silent no-op.

## MCP / Abilities API

On WordPress 6.9 and newer the plugin registers three abilities, which any MCP
client connected to the site can call:

| Ability | Capability required |
|---|---|
| `ai-visibility/get-llms-txt` | `read` |
| `ai-visibility/get-site-summary` | `read` |
| `ai-visibility/regenerate` | `manage_options` |

## Hooks

Every hook receives the value it should filter, and falls back to the unfiltered
value if a callback returns the wrong type.

| Filter | Filters |
|---|---|
| `ai_visibility_llms_txt` | The complete `llms.txt` |
| `ai_visibility_llms_full_txt` | The complete `llms-full.txt` |
| `ai_visibility_ai_txt` | The complete `ai.txt` |
| `ai_visibility_identity_json` | The identity array, before encoding |
| `ai_visibility_markdown` | A page's complete Markdown |
| `ai_visibility_markdown_content` | Just the converted body |
| `ai_visibility_markdown_meta` | `['Key' => 'Value']` metadata lines |
| `ai_visibility_markdown_before_content` | Markdown inserted above the body |

```php
// Add structured metadata to events, above the prose.
add_filter( 'ai_visibility_markdown_meta', function ( array $meta, WP_Post $post ): array {
    if ( $post->post_type === 'event' ) {
        $meta['Starts']   = get_post_meta( $post->ID, 'start_date', true );
        $meta['Location'] = get_post_meta( $post->ID, 'venue', true );
    }

    return $meta;
}, 10, 2 );
```

## Development

```bash
composer install
composer qa            # lint, style, PHPCS, PHPStan, tests — what CI runs
composer test          # tests alone
composer format        # apply the code style
```

The quality gate is described in [CONTRIBUTING.md](CONTRIBUTING.md). Reporting a
vulnerability: [SECURITY.md](SECURITY.md).

## Contributing

Contributions are welcome: see the [contributing guide](CONTRIBUTING.md). Report security issues privately, as described in the [security policy](SECURITY.md).

## License

AI Visibility is open-source software licensed under the [MIT License](LICENSE). © [RuBee group](https://rubee.group)
