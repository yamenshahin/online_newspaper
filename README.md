# Sharaka Online Newspaper — Hello Elementor Child Theme

[![WordPress](https://img.shields.io/badge/WordPress-1172B7?style=flat-square&logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS_v4-38B2AC?style=flat-square&logo=tailwind-css&logoColor=white)](https://tailwindcss.com/)
[![Elementor](https://img.shields.io/badge/Elementor-92003B?style=flat-square&logo=elementor&logoColor=white)](https://elementor.com/)
[![ACF Pro](https://img.shields.io/badge/ACF_Pro-00E6A1?style=flat-square&logo=wordpress&logoColor=black)](https://www.advancedcustomfields.com/)
[![Node.js](https://img.shields.io/badge/Node.js-339933?style=flat-square&logo=nodedotjs&logoColor=white)](https://nodejs.org/)
[![WP-CLI](https://img.shields.io/badge/WP_CLI-000000?style=flat-square&logo=wordpress&logoColor=white)](https://wp-cli.org/)

An Arabic (RTL) news theme for Sharaka Online Newspaper, built as a child of `hello-elementor`. Each page is assembled from ACF Flexible Content sections. Departments brand their own pages with a logo, color and footer. The theme also includes directories for public entities, speakers, events and cars.

---

## Requirements

| Dependency           | Notes                                                                                   |
| :------------------- | :-------------------------------------------------------------------------------------- |
| WordPress + PHP 8.x  | Code uses typed signatures and nullable return types.                                   |
| Hello Elementor      | Parent theme (`Template: hello-elementor`).                                             |
| Elementor            | Footer template, built from the theme's shortcodes. The header is Hello's PHP header, overridden in `template-parts/dynamic-header.php`. |
| ACF Pro              | **Required.** Post types, taxonomies and field groups are defined in `acf-json/` (all but `user_submits`, see the note below). |
| Node.js              | Only needed to rebuild CSS (Tailwind CSS v4 via `@tailwindcss/cli`).                    |
| WP-CLI (optional)    | For flushing rewrites/cache after deploys.                                              |

> Custom post types and taxonomies are **not** registered in PHP. ACF Pro loads them from `acf-json/`. If ACF is inactive, these post types and taxonomies are not registered and their templates have nothing to show. The one exception is the entity-submissions staging type `user_submits`, registered with `register_post_type()` in `inc/submissions/post-type.php` (see *Entity submissions*): only its two field groups (`group_submission`, `group_submission_review`) live in `acf-json/`, so the type stays registered without ACF but its form and review fields do not.

---

## Content Model

### Post types

| Slug          | Label        | Permalink               | Notes                                                    |
| :------------ | :----------- | :---------------------- | :------------------------------------------------------- |
| `post`        | Articles     | `/news/{id}/`           | Hero lead, featured and trending layouts.                |
| `program`     | Programs     | `/program/{id}/`        | Grouped by `program_series`.                             |
| `infographic` | Infographics | `/infographic/{id}/`    |                                                          |
| `interview`   | Interviews   | `/interview/{id}/`      |                                                          |
| `video`       | Videos       | `/video/{id}/`          |                                                          |
| `podcast`     | Podcasts     | `/podcast/{id}/`        | `podcast_reels` relationship → reels.                    |
| `reel`        | Reels        | `/reel/{id}/`           | `parent_podcast` relationship → podcast.                 |
| `car`         | Cars         | `/car-directory/…`      | Spec fields (power, torque, price, …) + filters.         |

ID-based permalinks are registered in `functions.php` (rewrite rules + `post_link` / `post_type_link` filters).

### Taxonomies

| Slug                 | Applies to             | Purpose                                                                  |
| :------------------- | :--------------------- | :----------------------------------------------------------------------- |
| `department`         | All content types      | Sections of the paper; each has its own logo, color, icon, footer and layout. |
| `geographic`         | All content types      | Regions → countries → cities.                                            |
| `government_entity`  | All content types      | Saudi government bodies (profile, socials, extra info).                 |
| `private_entity`     | All content types      | Private sector companies.                                               |
| `international_entity` | All content types    | International bodies (same metadata as government). Flat for now: no groups. |
| `speaker_influencer` | All content types      | Public figures.                                                         |
| `event`              | All content types      | Events with organizer and location groups.                              |
| `post_editor`        | All content types      | Editor attribution. Each editor has a page (`/post_editor/{slug}/`), linked from the byline of single views (`render_post_byline()`). The optional `photo` is the writer's portrait beside opinion pieces and on that page. |
| `program_series`     | `program`              | Groups programs into series.                                            |
| `car_make` (make → model), `car_year`, `car_origin`, `body_type`, `fuel_type`, `transmission`, `drivetrain`, `car_feature` | `car` | Car directory facets. |

The built-in `category` and `post_tag` are unregistered for every post type.

**The newsroom's editor.** Most items carry no editor. They are credited to the Editors term named «فريق تفاعل السعودية» (`TEAM_EDITOR_NAME`, `inc/editors.php`), an editor like the others: its name is printed where such an item shows an editor (the byline, the card labels on department pages, the opinion list), and a filter on it also takes the items without an editor (`parse_tax_query`), so its page and its «More» lists show them beside the items given to it by hand. The term is found by its name: until it is added in the dashboard, those items show «تفاعل السعودية» as plain text and no query changes. The dashboard keeps the exact filter, and leaves this editor out of the Editors box on the edit screen and in Quick Edit: it is the default, so there is nothing to tick. On 20,000 posts that filter costs about 150 ms per list of news.

**Editorial flags.** Posts, programs, interviews, infographics and videos have three switches in the «Editorial Flags» box of the edit screen (`acf-json/group_editorial_flags.json`): `editor_pick` (the editors' picks list), `is_opinion` (the opinion list) and `evergreen` (the archive row). They feed the site-wide sections below, so no list has to be kept by hand on the homepage and on every department.

**News or article.** Posts have a «News item» switch in the side box «News or article» (`is_news`, `acf-json/group_post_kind.json`). Off, the default, means an article; on means news. Nothing in the theme reads it yet: `get_field('is_news', $post_id)` is true for news.

FAQs in post content are plain HTML: `<details class="faq-item"><summary>Question</summary><div class="faq-answer">Answer</div></details>`, collapsed on the site (styles in `src/input.css`) and shown open in the Classic Editor (`assets/css/editor-style.css`). Write new ones the same way in the Text tab. The old theme's `[jnews_faq]` / `[faq_item]` shortcodes were converted with `wp faq convert --backup=<file>` (`inc/faq-cli.php`; `--dry-run` to preview, `wp faq restore <file>` to undo).

The old site's "video or tweet link" field (`_program_video` meta, not read by the theme) was moved into the content of programs and videos: `wp program-video embed --backup=<file> [--post_type=video]` (`inc/program-video-cli.php`) puts it at the top of the post content, a tweet as Twitter's embed code, a YouTube link as a bare URL that WordPress embeds (same `--dry-run` / `restore` as above).

---

## How Pages Are Built

### Layout Engine (ACF Flexible Content)

The `department_sections` field ("Department Layout Engine") is attached to **the front page** and to **every department term**. Each row renders `template-parts/sections/{layout}.php`:

`hero_lead_section` · `posts_section` · `programs_section` · `program_tabs_section` · `program_series_section` · `infographics_section` · `interviews_section` · `videos_section` · `podcasts_section` · `speakers_section` · `geographic_section` · `filter_section` · `shorts_section` · `trending_section` · `editors_opinion_section` · `evergreen_section` · `cars_section` · `car_home_section` · `car_origins_section` · `car_compare_section` · `car_highlights_section` · `social_section` · `ad_banner_section` · `ad_slider_section` · `ad_code_section`

- **Site-wide sections** (`shorts_section`, `trending_section`, `editors_opinion_section`, `evergreen_section`; `inc/shared-sections.php`): `shorts_section` and `evergreen_section` show the same content on the homepage and on every department (the page's department only sets the header icon). `trending_section` and `editors_opinion_section` cover the whole site on the homepage and only the department on its page, so a reader who opens a department stays in it: there the band lists the department's most read articles instead of entities, and the opinion column becomes the department's most viewed infographics. The taxonomy filters are not applied, so these sections are hidden while a filter is active (`?geographic=…`) and skipped on entity archives. Their items are labelled with their own department.
  - `shorts_section`: a swipeable strip of round thumbnails of the newest Shorts of the YouTube channel in `channel_id` (`inc/youtube-shorts.php`: the channel's public Shorts feed, no API key; the last good list is kept in the option `youtube_shorts_<channel id>` and refreshed every 30 minutes, with a 5-minute pause after a failed try). A click opens a vertical player on the page (`assets/js/shorts.js`): next / previous by buttons, arrow keys and swiping, the next video starts when one ends. The player shares the YouTube player object Google Analytics attaches to the iframe, and treats a Short starting over by itself as its end.
  - `trending_section`: a coloured band across the page (the brand purple `--color-brand-purple` of `src/input.css` on the homepage, the default primary colour `--color-primary-default` on every department: fixed, not the department's own colour) with the eight entities and events most written about (numbered, each with its kind and its number of items) beside the three most watched videos. Both look at the items published in the last `period_days` days: the entities are ranked by their number of items (`get_most_covered_entities()`), the videos by `post_views_count`; a period with too few of them widens (30, 90, 365 days, then all time). On a department page the first list is instead that department's eight most read articles (`post_views_count`, same period and widening, each with its label and its age) and the videos are the department's. Cached for 15 minutes, per department. The first list replaced «most read» (job posts filled it): its title is fixed and the row's `read_title` field is no longer read.
  - `editors_opinion_section`: the newest items flagged «Editors' pick» in a bordered list (on a department page: that department's picks), beside the newest posts flagged «Opinion piece» with the round photo of their writer (the post's first Editor term: its `photo`, or the first letter of the name); on a department page that second column is instead the department's most viewed infographics of the last 30 days (a chart icon and the short title «Most viewed», so the header stays on one line beside the picks; as many as `opinion_limit`, 3:4 images). A list without items is left out, and the section with it when both are empty.
  - `evergreen_section`: a row of older stories: the items flagged «From the archive» first, then the most viewed items older than `min_age_days` days. The row changes once a day.
- `car_highlights_section`: four cars of the recent model years, one per make, picked at random once a week (`inc/cars/highlights.php`). The pick is seeded with the week, so every page and every cached copy shows the same cars until the week turns (Sunday); cars with a photo and a price in riyals are preferred.
- `car_compare_section`: the visitor picks two to four cars (make → model → trim) and gets their prices and specifications side by side (`inc/cars/compare.php`, `assets/js/car-compare.js`). The comparison lives in the URL (`?car_compare=ID,ID#car-compare`), so it can be shared; a shared link is rendered by the server. The picker lists are cached per data version (`car_compare_models_*`, `car_compare_cars_*` transients, one day).
- `program_tabs_section`: a row of program logos (Program Series field `logo`, or a placeholder with the name); a click shows that program's latest episodes in the posts section's grid (`grid_layout`). The program with the newest episode comes first. The programs rotate every `rotation_interval` seconds (default 5), paused while the mouse or focus is in the section or the logo row is off screen, and stop once the visitor picks a program or moves the row.
- `car_origins_section`: the car brands by country of origin (flag tiles) with a button to the car directory; the same grid closes `car_home_section`. On the front page and every department except cars, last; skipped on entity archives.
- `social_section` is hidden in the editor when you edit a regular page.
- Section titles and subtitles defined on the homepage are reused as labels across the site (`get_dynamic_cpt_labels()`, `get_dynamic_taxonomy_labels()`), so UI strings aren't hardcoded.

### Templates

| Template                         | Behavior                                                                                         |
| :------------------------------- | :----------------------------------------------------------------------------------------------- |
| `front-page.php`                 | Renders the homepage Layout Engine.                                                              |
| `taxonomy-department.php`        | Renders the department's Layout Engine. `?view={post_type}` switches to one post type, paginated. Taxonomy query args (`?geographic=…`) filter the sections. |
| `taxonomy-{entity}.php`          | `geographic`, `government_entity`, `private_entity`, `international_entity`, `speaker_influencer`, `event`, `post_editor`: a profile header followed by the **homepage** Layout Engine, filtered to that term. Layouts in `get_term_archive_skip_layouts()` are skipped. |
| `single.php`, `single-podcast.php`, `single-reel.php`, `single-car.php` | Single views. A published news post carries the «Ask your AI assistant about this story» bar under its byline (`inc/ai-bar.php`): four plain links that open ChatGPT, Google's AI Mode (the Gemini button), Claude and Grok with a ready prompt (the story's title, its address, a request to sum it up and name the newspaper as the source). The bar is in the department's colour, with a white or dark label, whichever reads on it; the pills carry the assistants' marks (`assets/images/ai/*.svg`, from `@lobehub/icons-static-svg` 1.107.0, MIT). |
| `archive-car.php`                | Cars directory (wraps `cars_section`).                                                           |
| `search.php`                     | Results for every `?s=` request, including `?s=…&post_type=…`. See *Site search* below.          |

### Department context & branding (`inc/department-context.php`)

`get_context_department()` works out which department the current request belongs to: the department archive, the first department of a single post, or the `cars` department on car screens. The site then uses that department for:

- the **custom logo** (`theme_mod_custom_logo` filter),
- the **theme color**, injected as CSS variables in `wp_head`,
- the **footer**, via shortcodes.

If a department leaves a field empty, `get_department_field_with_fallback()` uses the value from the fallback department instead.

### Entity browsing (`inc/taxonomy-helpers.php`)

Tabbed, searchable browser for hierarchical entity taxonomies (`template-parts/entities/entity-browse-section.php`). The server renders only the tabs; each group's entities are fetched from `/hello/v1/entity-nav` the first time its tab is opened (the first visible group is preloaded), and the search box queries `/hello/v1/entity-search` across all four taxonomies (`get_entity_taxonomies()`). Entities are listed alphabetically; no post counts are shown.

Each taxonomy's term map (id, name, parent, link, normalized name) is cached in a transient for a day and cleared when a term is created, edited or deleted. Links are stored in the map, so rendering never calls `get_term_link()` per term. `normalize_entity_text()` in PHP and `normalizeArabic()` in `assets/js/filters.js` must stay identical.

### Cars directory (`inc/cars.php`)

- Taxonomy facets, numeric range filters (`price`, `power`, `torque`, `engine`, `seats`), exact-match text filters (`transmission`, `drive`), plus a text search.
- Filters live in the URL as GET parameters. `assets/js/filters.js` updates the results over AJAX, without a full page reload.
- The `cars` department term (slug `cars`) supplies the logo and accent color for all car screens.
- Virtual pages (routed in `inc/cars/directory.php`, the main query stays the car archive): `/car-directory/prices/<range>/` (`price-range.php`) and `/car-directory/brands/` (`car-brands.php`: every brand grouped by origin, opened by the «كل العلامات» tile).
- Currencies: a car's price is in the currency stored on it (`price_currency`). `car_currencies()` in `inc/cars/helpers.php` is the only list of them: the dropdown of the car edit form (`inc/cars/admin.php`), every printed price (`format_price()`) and the riyal-only figures read it. Budget pages, the price filter and the weekly picks are in riyals and leave out cars priced in another currency (`car_foreign_price_ids()`). A new currency is one more line in `car_currencies()` plus its Arabic in `languages/ar.po`.
- `wp cars prices <list> [--dry-run]` sets prices and currencies from a price list (cars, model years, the stored price lists of origins / makes / models) and writes every difference to a report file.

### Site search (`inc/site-search.php`)

- `/?s=` searches posts, programs, interviews, infographics, videos, podcasts and reels (`get_site_search_post_types()`). Pages and cars are left out. A `post_type` in the URL narrows the search to one of those types.
- A term shorter than 2 characters (`SITE_SEARCH_MIN_LENGTH`) skips the database query, and `search.php` shows a prompt instead.
- `search.php` renders each result with `template-parts/cards/card-{type}.php`, or `card-post` when a type has no card. Reel images start at 16:9 and grow to fill their row.
- The form lives in `template-parts/search/search-form.php` and sends `s` to `home_url('/')`.
- Only the front-end main search query changes. Admin searches, feeds, REST and the cars directory's own query (`car_s`) keep core behaviour.

### Related content (`inc/related-content.php`)

`single.php` shows two rows of up to 4 cards under posts, programs, interviews, infographics and videos. Podcasts, reels and cars have no related section. Reels and cars never appear as related items, but podcasts can.

- **Main row (قد يهمك أيضًا):** always full. Editor picks come first, from the optional ACF `related_posts` field (up to 4, any content type). Items of the same post type ranked by shared terms come next. The newest items of the same department, then of the whole type, fill any remaining slots.
- **Strip (تغطيات أخرى حول الموضوع):** other content types, shown only when they share a specific term. Department filler is never used here, and the row is hidden when nothing qualifies.
- **Weights per shared term:** `program_series` 8, `speaker_influencer` / `event` 5, `government_entity` / `private_entity` / `international_entity` 4, `geographic` 2. A shared department, or a place used on 200+ items (`RELATED_BROAD_PLACE_COUNT`, e.g. السعودية), counts 1 and only breaks ties. Ties go to the newest item. There's no age limit.
- **Caching:** the ranked candidates are cached in a transient per post for 12 hours and cleared when the post is saved. The editor picks are read live, so editing them shows up at once.

---

## Entity submissions

Visitors can ask for a new entity or event page («طلب إضافة»). A request is a `user_submits` post (pending, never public); the clerk reviews it in wp-admin and «نشر» turns it into a term of the chosen taxonomy (`government_entity`, `private_entity`, `event`, `international_entity`) with the ACF values copied over. Code: `inc/submissions/` (`registry.php` constants, taxonomy registry, depth rules and the REST route; `roles.php` role and lockout; `post-type.php` CPT and clerk screens; `form.php` shortcodes and validation; `approval.php` publish/reject; `notifications.php` e-mails and digest) and `assets/js/submissions.js` (the parent picker, front end and admin).

**Pages.** Two pages must exist: `submit-entity` with `[entity_submit]` and `my-account` with `[entity_account]`. The slugs can be changed with the `submission_page_slug` filter (`$slug, $which`, where `$which` is `submit` or `account`). Both pages send no-cache headers and tell LiteSpeed not to cache them (`litespeed_control_set_nocache`); any other page cache must exclude them by hand.

**Accounts.** Settings → General: *Anyone can register* on, default role «مُرسل» (`submitter`, `read` only). Subscribers are treated the same way: anyone who cannot `edit_posts` is kept out of wp-admin (profile page included), gets no admin bar and lands on `my-account` after login. Passwords are set through «نسيت كلمة المرور؟» on the account page.

**Google login (Nextend Social Login).** Settings → Nextend Social Login → Google: enter the client id and secret, verify, enable. Authorised redirect URI in the Google console: `https://tafaol.sa/wp-login.php?loginSocial=google`. Leave *Fixed redirect URL* empty: with a fixed URL Nextend skips `login_redirect` and submitters would not land on their account page. The Google button appears on `my-account` only once the provider is enabled.

**Clerk workflow** («طلبات الإضافة» in the admin menu; editors and administrators):

- The edit screen shows the request fields, the term field group of the chosen type (the same group the taxonomy uses), the «مراجعة الطلب» box and the read-only «بيانات الطلب» box (submitter, uploads, possible duplicates, last error).
- «نشر» publishes: a term is created with the request's name, slug and parent, the ACF values are copied to it, the request keeps the term id in `_result_term_id` and the submitter gets an e-mail. When something is wrong (no slug, duplicate name or slug, wrong parent level) the request goes back to pending and the reason is shown as a notice and in «بيانات الطلب».
- Rejection: write «سبب الرفض» and press «حفظ بإنتظار المراجعة» (the request is trashed, its uploads are deleted and the reason is mailed), or «نقل إلى سلة المهملات» for a rejection without a reason. «استعادة» from the trash brings the request back as pending with the reason cleared.
- Slug rule: Latin lowercase letters, digits and hyphens only, from «الرابط (slug)» or, when empty, from the English name. Arabic is never transliterated; without a Latin slug the request cannot be published.
- After approval, edits are made on the term; the request is a frozen copy. Rejecting deletes the submitter's uploads, approving keeps them (they belong to the page now).
- Parent level: a request sits under the last level of its taxonomy (a sector for government entities, a root for events, none for international entities). Depths are computed from the term tree, never hard-coded.

**Notifications.** Approval and rejection e-mails go to the submitter; a daily digest of new requests goes to the admin e-mail (`submissions_daily_digest`, 06:00 UTC = 09:00 KSA). WP-Cron only runs with traffic, and `wp_mail` deliverability on Hostinger has to be checked (SMTP plugin if needed).

**Limits.** Per hour: 5 requests per user, 10 per IP, 60 site-wide. Images: jpg, png or webp up to 3 MB through the basic uploader only (submitters have no media library access).

Field groups `group_submission` and `group_submission_review` live in `acf-json/` and load from there; syncing them into the database is optional.

---

## Shortcodes

| Shortcode                         | Use                                                          |
| :-------------------------------- | :----------------------------------------------------------- |
| `[department_footer_branding]`    | Footer logo + label for the current department.             |
| `[department_footer_social]`      | Social links, then contact info, for the current department. |
| `[plain_menu name="…"]` / `[plain_menu location="…"]` | Flat, single-level menu links (optional `class`). |
| `[entity_submit]`                 | Entity submission form (page `submit-entity`): type picker, then an ACF form that creates a pending `user_submits` request. |
| `[entity_account]`                | Submitter account (page `my-account`): login form, greeting, request list with status. |

---

## Endpoints

| Endpoint                                         | Method | Purpose                                     |
| :----------------------------------------------- | :----- | :------------------------------------------ |
| `/wp-json/hello/v1/entity-nav`                   | GET    | `?taxonomy=&parent=` → entities under a group (id, name, link). |
| `/wp-json/hello/v1/entity-search`                | GET    | `?q=&taxonomy=all` → `{items, truncated}`: matching entities across taxonomies, max 100 per taxonomy (min. 2 chars). |
| `/wp-json/hello/v1/submission-parents`           | GET    | `?taxonomy=&parent=&term=` → one level of the submission parent picker: `{taxonomy, leaf_depth, parent_depth, depth, final, items, path}`. |
| `/wp-json/hello/v1/car-compare/models`           | GET    | `?make=` → models of a make (id, name), for the comparison picker. |
| `/wp-json/hello/v1/car-compare/cars`             | GET    | `?model=` → trims of a model, newest model year first (id, label, year). |
| `/wp-json/hello/v1/car-compare/table`            | GET    | `?ids=1,2,3` → `{ids, cars, html, url}`: the side-by-side table of two to four cars. |
| `/wp-json/newspapersite/v1/track-view/{id}`      | POST   | Page-cache-safe view counter (`post_views_count` meta). |
| `admin-ajax.php?action=cars_filter`              | POST   | Car results + filter chips HTML (nonce-protected). |

View counts are shown in a read-only meta box and a sortable **Views** column in the admin.

---

## Repository Structure

```text
hello-elementor-child/
├── acf-json/                  # ACF Local JSON: post types, taxonomies, field groups (source of truth)
├── assets/
│   ├── css/style.min.css      # Compiled Tailwind output (committed, enqueued)
│   ├── fonts/                 # SF Pro AR Display + Material Symbols subset (woff2)
│   ├── webfonts/              # Font Awesome solid + brands (woff2)
│   ├── images/                # Fallback images and icons
│   ├── js/filters.js          # Header search, show-more, entity tabs/search, cars AJAX filters
│   ├── js/shorts.js           # Short videos section: strip arrows + the vertical player
│   ├── js/car-compare.js      # Car comparison section: pickers, table, shareable URL
│   └── js/submissions.js      # Entity submissions: parent picker (front end + admin)
├── inc/
│   ├── cars.php               # Cars directory: filter state, queries, facet counts, URLs
│   ├── cars/                  # Car directory: URLs, display helpers, spec renderer, comparison, cars of the week, WP-CLI
│   ├── department-context.php # Current department + field fallback + theme color
│   ├── related-content.php    # Related rows under single items: picks, ranking, cache
│   ├── shared-sections.php    # Site-wide sections: header, most read / watched, editors' picks, opinion, archive row
│   ├── youtube-shorts.php     # Short videos section: the channel's Shorts feed
│   ├── site-search.php        # Searchable post types, short-term skip, result count text
│   ├── taxonomy-helpers.php   # Entity trees, caching, REST routes, term-archive skip list
│   ├── shortcodes/
│   │   └── department-footer.php
│   └── submissions/           # Entity submissions: registry, roles, CPT, form, approval, notifications
├── src/input.css              # Tailwind v4 entry (@theme tokens, fonts, custom CSS)
├── template-parts/
│   ├── archive/               # Shared CPT loop
│   ├── cards/                 # One card per content type
│   ├── cars/                  # Filter chips, taxonomy selects, "more" filters, results
│   ├── entities/              # Entity browse section
│   ├── profiles/              # Term profile headers, organizer, department nav
│   ├── related/               # Related content rows (single.php)
│   ├── search/                # Site search form
│   ├── sections/              # Layout Engine sections (one file per layout)
│   ├── department-single-cpt.php
│   ├── dynamic-header.php     # Hello's header + header search (see Gotchas)
│   └── header-search.php      # Header search toggle + panel
├── front-page.php
├── taxonomy-*.php
├── single*.php / archive*.php
├── search.php                 # Search results
├── functions.php              # Assets, permalinks, admin UI, labels, views, AJAX
└── style.css                  # Theme header only
```

`html/` (design references) and `commits.txt` are git-ignored local files.

---

## Development

### Setup

```bash
cd wp-content/themes/
git clone <repository-url> hello-elementor-child
cd hello-elementor-child
npm install
```

Activate **Hello Elementor** (parent) and this child theme, and make sure **ACF Pro** is active. ACF loads the post types, taxonomies and field groups from `acf-json/` automatically. To copy them into the database or edit them, use **ACF → Field Groups → Sync available**.

### Building CSS

`src/input.css` compiles to `assets/css/style.min.css`, which is the only stylesheet the theme enqueues. Tailwind scans every `.php` file in the theme for class names. `package.json` has no npm scripts yet, so run the CLI directly:

```bash
# Development (watch)
npx @tailwindcss/cli -i ./src/input.css -o ./assets/css/style.min.css --watch

# Production
npx @tailwindcss/cli -i ./src/input.css -o ./assets/css/style.min.css --minify
```

Commit the rebuilt `style.min.css`. The enqueue uses `filemtime()` for its version string, so browsers fetch the new file without manual cache busting.

### After deploying

Flush rewrites after changing post types, taxonomies or permalink rules, then clear caches:

```bash
wp rewrite flush
wp cache flush
```

---

## Gotchas

- **Hardcoded Elementor post IDs.** `remove_elementor_post_stylesheet()` dequeues `elementor-post-173742` and `elementor-post-16`, which are specific to this site. Update both IDs if the footer template or default kit changes.
- **The header template is a copy of Hello's.** `template-parts/dynamic-header.php` is Hello Elementor 3.5.1's file plus the commented "Child theme: header search" blocks. After a Hello update, run `diff -u --strip-trailing-cr ../hello-elementor/template-parts/dynamic-header.php template-parts/dynamic-header.php` in this folder; anything besides those blocks is an upstream change to copy in. The override is only used while Elementor's **Header & Footer** feature (Hello Theme, under Elementor settings → Features) is active and Hello's "Disable theme header and footer" is off. Otherwise Hello renders `template-parts/header.php`, which has no search.
- **Performance tweaks.** The theme dequeues the block library, global styles and Elementor's Google Fonts (Roboto). Icons are self-hosted and compiled into `style.min.css`. Font Awesome 6.5.1 comes from the npm package and includes only the solid and brands sets. Material Symbols is preloaded.
- **Material Symbols is a subset.** `assets/fonts/material-symbols-outlined.woff2` contains only the icons the site uses: close, corporate_fare, expand_more, flag, graphic_eq, info, movie, person, play_arrow, podcasts, search, search_off, share, timer, tv, videocam, visibility. `flag`, `info` and `visibility` come from the About page content (`/about-us/`), not from theme files, so check page content too before trimming the list. A new icon renders as plain text until you re-download the font. Open `https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&icon_names=<comma-separated, alphabetical>&display=block` in Chrome and save the woff2 file it links to. Then bump the `?v=` on the font URL in both `src/input.css` and the preload in `functions.php` (they must match), or browsers keep the old cached font and the new icons show as words. Also, only the FILL 0 style is included, so `font-variation-settings: 'FILL' 1` has no effect.
- **Font Awesome icons need the `fas` or `fab` prefix.** `far` (regular) isn't loaded.
- **Rank Math's virtual `robots.txt` is turned off**, so serve a physical `robots.txt` instead.
- **Cars branding** requires a `department` term with the slug `cars`.

---

## Got a Project in Mind?

If you're looking for a consultant, or full-stack dev to build, scale, or optimize your next project, let's chat!

- **Email:** [yamenshahin@gmail.com](mailto:yamenshahin@gmail.com)
- **WhatsApp:** [+201097444740](https://wa.me/201097444740)
- **GitHub:** [github.com/yamenshahin](https://github.com/yamenshahin)
