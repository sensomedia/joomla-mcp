# Senso MCP — Changelog

## 1.8.5 - 2026-12-21
### Added
- Categories: the alias of a category can now be changed; the addresses of its subcategories follow.

## 1.8.4 - 2026-12-11
### Fixed
- A tool called with a value outside its list of allowed values (for example `state: -2` where only 0 or 1 are accepted) is now refused with a clear message, and nothing is changed. Before, some tools fell back to a default value and could do the opposite of what was asked.

## 1.8.3 - 2026-12-08
### Fixed
- Articles and categories: on sites with caching enabled, custom field values set when creating or updating an item could be missing (or still show the previous values) on the public page until the next save.

## 1.8.2 - 2026-12-06
### Fixed
- Categories: moving or reordering a category while another category change was still being saved could give two categories the same position, so that they then moved together. Category changes made through MCP now run one at a time, and if the category tree is found damaged it is rebuilt automatically (the tool says so in its reply).
### Changed
- Reordering a category is now recorded in the User Actions Log.

## 1.8.1 - 2026-12-05
### Changed
- Public article, category and tag addresses returned by the tools are resolved more strictly: only redirects within the site are followed, and the site's certificate is checked.
- OAuth access tokens are signed with a key dedicated to Senso MCP. Access tokens issued before this update are renewed automatically by the AI client; no new authorization is needed.

## 1.8.0 - 2026-11-29
### Added
- Settings: new "External connections" section where a Super User adds the credentials that add-ons use to call third-party services (first one: Google Search Console, with Senso MCP SEO 1.3.0). Credentials are stored encrypted and never shown again; they can be tested, replaced or deleted, and each change is recorded in the User Actions Log.
- New permission "Google Search Console via MCP" (Senso MCP Options > Permissions), so that administrators who are not Super Users can use the Search Console tools.

## 1.7.4 - 2026-11-26
### Changed
- Settings: changing the site's .htaccess file (server rules, OAuth "Repair") now requires a Super User, as Global Configuration does; other administrators see the rules to copy but no buttons.

## 1.7.3 - 2026-11-26
### Changed
- Settings page reorganised in three blocks: common requirements, OAuth connection and Joomla API token connection (optional), each with its own status. The client configuration (JSON) and the Claude Desktop bundle are now shown with the token connection they are used for.
### Added
- Settings: the user groups allowed to connect ("Web Services Login" permission, needed for OAuth and token connections) are shown and can be changed directly, with the same safeguards as Global Configuration.
- Settings: members of the groups allowed to use Joomla API tokens who have no active token are listed for information.
### Fixed
- When the site is offline, signing in on the offline page during an OAuth connection now brings you back to the authorization page instead of the home page.

## 1.7.2 - 2026-11-26
### Changed
- Joomla API token connections now follow Joomla's own API rules: they are refused when "API Authentication - Web Services Joomla Token" is disabled, and only Super Users can use them when "User - Joomla API Token" is disabled.
- Settings: the two Joomla API token plugins are marked as needed for token connections only; OAuth connections work without them, and "Enable all" no longer turns them on.

## 1.7.1 - 2026-11-24
### Fixed
- When installing or updating an add-on from the Plugins & Tools page fails, the message now gives the reason (for example the Senso MCP version the add-on requires).
- Article and category write tools are available to users allowed to create or edit in some categories only (for example a single Blog category); each write is still checked against the target category or article.
- Changing the state of or deleting articles is checked article by article, so it also works for users allowed to do it in some categories only.

## 1.7.0 - 2026-11-22
### Fixed
- Version history tools (list, keep, delete, restore) work again on Joomla 5.
- Restoring a version now also brings back the article's images, options, metadata and editorial links.
- Versions saved within the same second are listed in a stable order.
- A version marked "keep forever" can no longer be deleted, as in the back-end.
- Reading or creating an unpublished article no longer adds 404 entries to the Redirects manager.
- Editorial links (Link A/B/C) are saved like in the back-end: international domain names are converted and anchors are kept.
- Articles and article resources now also respect the access level of their category.
- The "update available" notice compares versions correctly (1.10 is newer than 1.9).
- `list_installed_components` shows the component names instead of raw language keys.
- New installs: the scheduled maintenance task is created with its own permissions.
### Changed
- `search_articles` and `list_tags` search like the back-end lists: title, alias and note, with the `id:` prefix (`author:` and `content:` for articles).
- Tags whose access level the user does not have are no longer listed for non-administrators.
- Ids and other numbers are returned as numbers in article and tag results.
- Tags attached to articles and contacts are listed in alphabetical order.
- Enabling the JCH cache plugins and the required plugins (Settings page) is now recorded in the action log.
- Reads and writes go through Joomla's own models and helpers, for better compatibility with Joomla updates and with plugins that react to content changes.
- New helpers for add-ons (ordering, pagination); add-on versions that use them require Senso MCP 1.7.0.

## 1.6.1 - 2026-11-20
### Fixed
- Saving an article (or other content) through Senso MCP no longer fails with "Error loading menu: api" when a third-party plugin, such as SpeedCache or a Smart Search content plugin, reads the site menu during the save. These plugins now get the site menu, so the save is reported correctly and their own work (for example clearing the page cache) is done.

## 1.6.0 - 2026-11-19
### Added
- New free plugin "Senso MCP - Contacts", included in the package: list, read, create, change, publish and delete contacts of the Joomla Contacts component, with their categories and custom fields, with separate "read" and "manage" permissions.
- New free plugin "Senso MCP - Banners", included in the package: banners, clients and categories of the Joomla Banners component, impression and click statistics, and a check that a Banners module actually displays them. Custom banner code can only be set by users allowed to publish unfiltered HTML.
### Fixed
- Publishing, unpublishing, trashing and deleting articles, categories and tags through Senso MCP now appear in the Joomla action log, like changes made in the back-end.
### Changed
- The guarded HTTP client used by the tools can now return a redirect without following it (needed by the Senso MCP — Redirects add-on).
- New helper for add-ons, so that their state changes and deletions are recorded in the action log as well. Add-on versions that use it require Senso MCP 1.6.0.

## 1.5.2 - 2026-11-18
### Fixed
- On single-language sites, article, category and tag links no longer end with a useless `?lang=xx-XX`.

## 1.5.1 - 2026-11-18
### Fixed
- Authors allowed to edit only their own articles can now read their own unpublished articles with `get_article` and find them with `search_articles`.

## 1.5.0 - 2026-11-17
### Added
- Two-step confirmation for destructive tools: the first call returns a preview of the changes and a single-use token valid 5 minutes; the change is applied only when the tool is called again with the same arguments and this token.
- Plugins can now offer MCP resources and guided prompts, alongside their tools.
- Tools now tell MCP clients whether they only read data or may change or delete it, so the client can ask before running them.

## 1.4.8 - 2026-11-16
### Fixed
- Subform custom fields (repeatable fields such as a FAQ with question/answer columns): values sent with the sub-field names or titles as keys were saved, but the rows stayed empty in the article and category edit forms. They are now converted to the keys Joomla expects (`field<ID>`), and a subform sent with unknown keys is refused with the list of expected keys instead of being saved.
### Changed
- `list_article_fields` and `list_category_fields` now describe each subform field: its sub-fields with the key to use, whether it is repeatable, the maximum number of rows and an example value. Rows can be sent as a simple list.

## 1.4.7 - 2026-11-11
### Fixed
- Cursor (and other clients that open an event stream after connecting) stopped with "Failed to open SSE stream: Not Acceptable". The MCP server now answers as the MCP specification expects, and these clients carry on normally.

## 1.4.6 - 2026-11-11
### Fixed
- Settings page, "User - Joomla API Token": the Public and Guest groups are no longer offered in the list of groups to add.

## 1.4.5 - 2026-11-07
### Added
- New option "OAuth discovery without /.well-known/" (Options → Security), for hosts whose server answers the `/.well-known/` addresses itself (for example SiteGround). OAuth clients (ChatGPT, claude.ai) then find the sign-in settings under `/api/`, so no server rule is needed. Off by default.
- Settings page, new "OAuth sign-in" card: when the `/.well-known/` addresses do not answer, a "Repair automatically" button tries the `.htaccess` rule first, then the discovery under `/api/`, checks each step and keeps nothing that does not work. The manual fixes and a message ready to send to your host's support stay available below.
- Settings page, required plugins: a disabled plugin can be enabled from the page ("Enable", or "Enable all").
- Settings page, "User - Joomla API Token": shows the user groups allowed to use a Joomla API token, and lets you add or remove groups.
### Changed
- The 401 answer of the MCP server now points to the OAuth metadata under `/api/`, which every host can serve.
- Joomla API tokens are accepted only for the user groups allowed in the "User - Joomla API Token" plugin, as in the Joomla API.
### Fixed
- German, Spanish, Italian, Dutch and Portuguese: the "Connections with an outdated tool list" panel and the experimental list_changed option are now translated.

## 1.4.4 - 2026-11-04
### Changed
- Error log: when an error comes from inside Joomla or a library, the log entry now also names the extension code that triggered it, to find the cause faster.

## 1.4.3 - 2026-10-30
### Fixed
- OAuth sign-in (claude.ai) now works when Joomla is installed in a subfolder (e.g. `https://example.com/site/`). The OAuth metadata was not found there, so the connector stopped at "Looking up sign-in settings".
### Changed
- Settings view, sites in a subfolder: new check for the OAuth metadata at the root of the domain, with the rule to add there when it fails. The suggested rules now include the subfolder.
- Settings view, server directives: each one now says which file to edit (full path) and where to put the lines. The nginx instructions no longer assume a hosting panel; the Plesk-specific variant is shown separately.
- New "Add to .htaccess automatically" button: the lines are added at the top of the file, between Senso MCP markers, after a backup copy. The change is undone by itself if the site stops answering or the check stays red. A "Remove" button takes the block out again. At the root of the domain, the rest of the file (which may belong to another application) is kept as is.
- LiteSpeed servers are detected and get the `.htaccess` rules instead of nginx ones.

## 1.4.2 - 2026-10-29
### Fixed
- Dashboard, License section: with an add-on license only (e.g. YOOtheme Pro connector), the site no longer shows "This domain is not declared for your license". Add-on licenses are not tied to domains; the dashboard now says so.

## 1.4.1 - 2026-10-26
### Added
- New `reorder_category` tool: places an article category before or after one of its siblings, or first / last under its parent.
### Changed
- The "reconnect your MCP client" notice on the Plugins page is now shown in red and can be hidden; it comes back as soon as the tool list changes (plugin installed, updated, enabled or disabled, tool switched on or off).
- The dashboard chart library is now shipped with the component instead of being loaded from a CDN.
### Security
- Stricter validation of OAuth PKCE code verifiers.
- `clear_cache` only accepts valid cache group names.

## 1.4.0 - 2026-10-20
### Added
- Reconnection warning: MCP clients load the tool list once, at connection time, so tools added or changed afterwards (a new plugin, a new parameter, an updated description) stay invisible until the user disconnects then reconnects the connector. The server now remembers the tool list each connection loaded and, when it no longer matches, prepends a notice to the next tool result asking the assistant to tell the user to reconnect (once per hour at most). Connections established before this version are asked to reconnect once, as a catch-up, at their first tool call after the update.
- Dashboard: a "Connections with an outdated tool list" panel lists the connections concerned, with a "Revoke" button for OAuth connections (forces re-authentication, hence a fresh tool list) and "Dismiss".
- An administrator notice is shown right after installing or updating a Senso MCP tool plugin or package.
- Experimental option (off by default): answer outdated connections with an SSE stream carrying the MCP `notifications/tools/list_changed` notification. In our tests claude.ai accepts the stream but does not reload its tools, so the option is only useful to try other MCP clients.

## 1.3.3 - 2026-10-20
### Security
- Unexpected errors (PHP, database, file system) are no longer returned verbatim to the MCP client or to the public OAuth endpoints. The caller gets a generic message with a reference id; the full detail is written to the site MCP log file (`administrator/logs/com_sensomcp.log.php`) and summarized in the MCP request journal under the same reference.
- The public OAuth discovery documents (`.well-known`) no longer list the scopes of every installed plugin: they only announce the generic `mcp` scope, which stands for everything the user may use at the consent step. This stops anonymous visitors from reading which paid plugins are installed, and stops the plugins from being loaded on every anonymous discovery request. Clients that request `mcp` (or nothing) are offered all available scopes, as before.
### Changed
- All extensions of the package now carry the package version number (the previous package shipped some plugins still labelled 1.3.1).

## 1.3.2 - 2026-10-17
### Security
- A refresh token presented again after it was already used now revokes the whole connection (new option: grace delay for network retries, 60 s by default); the assistant then asks to authorize again.
- The cleanup task keeps used refresh tokens for a few days (new option) so that such a reuse can be detected.

## 1.3.1 - 2026-10-17
### Security
- The right to use the API (`core.login.api`) and the account status are now checked on every request and at every token refresh, not only when the connection was approved.
- OAuth connections now have a maximum lifetime (new option, 90 days by default): after that, the assistant asks the user to authorize again.
- Dynamic OAuth client registration is rate-limited per IP address (new options: per hour and per day), and client names are cleaned before being shown on the consent page.
- Article version tools now only accept article versions, check the rights on that article (authors can manage the history of their own articles), and restore through the Joomla article form.
- Article links A/B/C and URL menu items no longer accept links with an executable scheme.

## 1.3.0 - 2026-10-16
### Security
- Permission checks now mirror the Joomla administrator more closely: content written through MCP goes through the Joomla forms and text filters, publishing fields (state, dates, featured, author) require the matching rights, and tools acting on administration areas require access to the corresponding manager. Accounts with limited rights may therefore see fewer tools, or get their articles created unpublished, exactly as in the administrator.
- Downloads triggered by a tool argument (media, extension packages, YOOtheme library) are validated more strictly, and MCP resources follow the reader's rights and the `content.read` scope.
- JSON-RPC batches are limited to 20 messages. The OAuth consent page now shows the host you will be redirected to.
### Added
- Shared form validation helper used by the Fields and Multilingual plugins (they require this version).
- Scheduled cleanup task: inactive dynamically registered OAuth clients are purged after 90 days (configurable).

## 1.2.13 - 2026-10-11
### Fixed
- `rebuild_jch_cache` / `clear_jch_cache(rebuild: true)` refused to run on JCH Optimize **9.4.2 Pro** with "Rebuild (recache) requires JCH Optimize Pro". JCH 9.4.2 dropped the `JCH_PRO` constant in favour of an `EditionInterface` service; the Pro edition is now detected through that service, with the constant kept as a fallback for older JCH versions.
- `rebuild_jch_cache` reported `started: true` on JCH 9.4.2 while nothing was rebuilt: JCH 9.4.2 added a single-use nonce to the signature of its recache endpoint, which rejected our ping with HTTP 403, and the tool never read the reply. The ping now uses JCH's own `RecacheTrigger` helper when present (older JCH versions keep the previous signature), and the tool reads the HTTP status: 202 = accepted, 409 = a recache is already running, anything else falls back to the background CLI and is reported in `web_ping`.

## 1.2.12 - 2026-10-11
### Fixed
- ChatGPT connector: the connection completed (OAuth, token) but no tool was ever listed. Since 1.2.0 the server answered the MCP 2026-07-28 `server/discover` probe with a discovery result that only advertised the handshake protocol 2025-06-18; ChatGPT then treated the server as "modern", found no mutually supported version and stopped before `tools/list` (Claude tolerated it). The probe is now answered with "method not found" (-32601), the standard reply of a handshake-based server, which makes every dual-era client fall back to `initialize` as expected. The probe is no longer written to the request log.

## 1.2.11 - 2026-10-08
### Added
- Licence section of the dashboard: when the store cannot be reached, the technical cause (cURL/TLS error, HTTP status, non-JSON reply) is now shown under the "Store temporarily unreachable" message and written to `administrator/logs/com_sensomcp.log.php`, so an outbound firewall or outdated CA bundle on the hosting can be diagnosed.

## 1.2.10 - 2026-10-05
### Added
- Custom field values on categories: `get_category` returns `fields`, `create_category` / `update_category` accept a `fields` object, and the new `list_category_fields` tool lists the fields applicable to a category (context `com_content.categories`).
### Fixed
- Custom field values with a structure (subform rows, structured third-party types) are now stored as Joomla does (JSON) instead of being broken into "Array" rows, and are returned decoded by `get_article` / `get_category`.

## 1.2.9 - 2026-10-03
### Fixed
- `create_article` / `update_article` now accept the article dates `created`, `publish_up` and `publish_down` (ISO 8601; a value without UTC offset is read in the site timezone). `publish_up`/`publish_down` can be cleared with null.
- `update_article` now accepts `alias`; it was previously impossible to change an article alias.
- `update_article`: changing one image attribute (e.g. the alt text) no longer wipes the other image values.
### Added
- `create_article` / `update_article` now cover the whole Publishing/Options tabs: `access`, `featured` (+ `featured_up`/`featured_down`, needs edit.state), `created_by`, `created_by_alias`, `note`, `metadata` (author, robots, rights) and `attribs` (article options); `metadata`/`attribs` are merged key by key on update. Images gain `image_intro_caption`, `float_intro`, `image_fulltext_caption`, `float_fulltext`.
- `get_article` now also returns `access`, `note`, `attribs`, `metadata`, `created_by_alias`, `created_by_name`, `modified_by_name`, `featured_up`/`featured_down`, `ordering`, `version` and `checked_out`.
- `search_articles` now returns `alias`, `featured`, `access`, `publish_up`/`publish_down`, and can sort by `publish_up`.
- Both write tools return the stored dates (UTC) and featured state after saving.

## 1.2.8 - 2026-09-29
### Added
- Debug mode: a tool that fails now also logs its error (message and origin), not only the call parameters.

## 1.2.7 - 2026-09-27
### Fixed
- Multilingual public URLs of all-languages articles, categories and tags now resolve reliably: the per-language URLs are resolved in parallel with a longer timeout, so they are no longer occasionally left partly untranslated (e.g. after a save).
- `update_article` and `create_article` now accept `metakey` (meta keywords); it was previously ignored.
### Added
- `get_article` now also returns the article's meta keywords (metakey), dates (created, modified, publish_up, publish_down) and author, so structured-data and other tools no longer have to look them up elsewhere.

## 1.2.6 - 2026-09-26
### Added
- Articles: the editorial Link A/B/C fields (Publishing tab) can now be read and written. `get_article` returns them and `create_article`/`update_article` accept a `links` object ({a,b,c} → {url, text, target}).

## 1.2.5 - 2026-09-25
### Added
- `*` (all-languages) articles, categories and tags now return one public URL per content
  language (a `urls` map) alongside `url`, each resolved to the site's canonical SEF.
### Fixed
- Dashboard: the "most used methods" counters are legible again (white text on the blue badge).

## 1.2.4 - 2026-09-23
### Fixed
- MCP responses are now shielded against stray PHP output. A warning, notice or deprecation
  raised by Joomla core or a third-party plugin during a tool call — for instance the
  nested-set rebuild behind `create_category` / `update_category` / `create_menu_item` /
  `update_menu_item`, or a folder scan by `list_media` — is logged instead of leaking into
  the response body. Fixes the `Unexpected token '<', "<br />\n<b>"... is not valid JSON`
  error seen on servers that keep PHP `display_errors` on.
- Plugin catalog is now fetched live (60-second anti-burst window instead of a 6-hour
  cache), with the stored copy kept only as an offline fallback when the store is
  unreachable. The local cache is also invalidated immediately when the license key is
  changed or the current domain is declared/reassigned. This fixes paid plugins staying
  stuck on "Your license does not cover this plugin" right after declaring the site's
  domain, and keeps coverage and available versions always up to date.

## 1.2.3 - 2026-09-10
### Added
- MCP `create_category` / `update_category`: the category meta description and image (with
  alt text and the "empty alt" option) can now be set from the tools.

## 1.2.2 - 2026-09-10
### Added
- Bundled changelog engine: the Update view now shows the release notes for each version,
  served dynamically with native Joomla caching.
### Changed
- Every manifest now declares its changelog URL, so the Manage and Update views link to the
  release notes.

## 1.2.1 - 2026-09-10
### Fixed
- Options screen title is now localized (it previously showed the raw language key
  `com_sensomcp_configuration`).
- Post-install/update changelog: now shown for recent versions and written in English
  (more international); the "installed/updated" wording follows suit.

## 1.2.0 - 2026-09-10
### Added
- Debug mode (Options → Security, disabled by default): logs every tool call with its
  parameters (sensitive fields redacted, long values truncated) to
  administrator/logs/com_sensomcp.log.php.
- MCP `server/discover` support (2026-07-28 protocol): no more "unknown method" errors
  with recent clients.
- `set_article_state` now supports archiving and moving to the trash (in addition to
  publish/unpublish).
### Security
- `delete_article`: permanent deletion now requires an explicit confirmation
  (confirm=true); without it, items are only moved to the trash (recoverable).

## 1.1.1 - 2026-09-09
### Added
- `set_article_state`: new archived (2) and trashed (-2) states.
### Security
- `delete_article`: confirmation safeguard before any permanent deletion.

## 1.1.0 - 2026-09-06
### Added
- Reworked Plugins screen: 100% AJAX, one-click update, version badge, responsive layout,
  uninstall.
- Catalog localized to the administration language.
- New-version notification banner on the dashboard.
- Five more languages: German, Spanish, Italian, Dutch, Portuguese (Brazil).

## 1.0.5 - 2026-09-05
### Fixed
- Installing a plugin from the catalog failed ("Download from the store failed") because the
  request did not include the site domain, now required by the store for seat control. The
  site domain is now sent, as it already was for automatic updates.

## 1.0.4 - 2026-09-04
### Changed
- Explained MCP tool refusal: when a per-element access check denies a tool, the explanatory
  message is now returned to the client on the call (instead of a generic refusal).

## 1.0.3 - 2026-09-03
### Security
- OAuth consent screen: now offers only the scopes the authorized account can actually use
  (Joomla rights), and never grants a scope beyond those rights even if the request is forged.
  Completes the alignment of MCP rights with the ACL (runtime enforcement was already in place).
### Fixed
- Installation error message: doubled apostrophe.

## 1.0.2 - 2026-09-03
### Fixed
- Plugin catalog: after entering or changing the license key, the "Plugins & tools" view
  stayed stuck on the "Get…" (purchase) button until the cache expired (6 h) or was manually
  refreshed. The cache is now tied to the license key and invalidates automatically as soon
  as it changes: covered plugins become installable on the next load.

## 1.0.1 - 2026-09-03
### Security
- **Alignment of MCP rights with the Joomla ACL**: each tool is now subject to the ACL of the
  token's user. A write tool (create/update/delete an article, module, extension…) is refused
  if the user lacks the matching Joomla right, even if the token holds the scope. `list()`
  hides unauthorized tools.
- **Read filtering**: article and category searches/reads now return only content visible to
  the user (access levels + published state); version history and module/YOOtheme settings
  reads require edit rights. No more leaking drafts, trashed or restricted content.
- **Anti-SSRF protection**: tools that make the server download a URL (extension
  install/update, media upload by URL) reject non-http(s) URLs and those resolving to a
  private or reserved address; page rendering is restricted to the current site.
- The native Joomla API token grants MCP access only if the account may log in via the API
  and is not blocked.

## 1.0.0-beta9 - 2026-08-31
### Fixed
- `rebuild_jch_cache` (site plugin): the rebuild did not start on Plesk hosting. Cause:
  `open_basedir` prevents `is_executable()` from seeing the PHP binary outside the vhost,
  while `exec` is allowed. The recache now primarily uses **JCH's signed web trigger**
  (`task=recache.run`, the mechanism behind the "Rebuild cache" button) — no exec or CLI,
  immune to `open_basedir` — with a fallback to the CLI spawn (PHP binary detection fixed by a
  `php -v` probe), then instructions.

## 1.0.0-beta8 - 2026-08-31
### Changed
- Aligned every package extension (engine + tool plugins) on the same version for install
  consistency.
### Added
- YOOtheme: explicit guidance in the layout-writing tools — for a full-width section use the
  "None" (empty) width, not "Expand" (which keeps a `uk-container-expand` wrapper with residual
  side padding).

## 1.0.0-beta7 - 2026-08-28
### Added
- Site plugin: JCH Optimize cache maintenance tools — `clear_jch_cache`, `rebuild_jch_cache`,
  `set_jch_cache_state` (enable/disable both JCH system plugins). The LLM checks that both
  plugins are active before clearing/rebuilding.
### Fixed
- `rebuild_jch_cache`: always passes `--live-site` to the CLI recache command (required when
  `live_site` is empty in configuration.php, otherwise the recache exited immediately with an
  error).

## 1.0.0-beta6 - 2026-08-26
### Added / Changed (YOOtheme plugin)
- **YOOtheme** plugin extended (37 tools) following real-world feedback: field binding reworked
  on YOOtheme's native `source` format (prefix/suffix filters, hide-if-empty, source
  article/#node/#parent), **repeatable sources** (subforms / collection fields), **composed
  sources** with if/if-else conditions, and **multi-field visibility conditions** (AND/OR/custom
  expression) — Essentials extended functions.
### Fixed
- Custom field name validation (hyphens vs underscores).

## 1.0.0-beta5 - 2026-08-26
### Added
- New **YOOtheme** plugin (paid, full bundle): 34 tools to drive YOOtheme Pro 5 over MCP —
  templates (layout models per category/tag), builder pages (articles), dynamic mapped fields,
  **official YOOtheme Library** (import pro designs + images), full customizer **settings**,
  builder **mega-menus/dropdowns**, **builder modules**, and saved My Layouts/Presets. Safe
  writing throughout (lock + snapshots + re-read). YOOtheme Pro 5 required; Essentials optional.

## 1.0.0-beta4 - 2026-08-25
### Fixed
- OAuth on a non-UTC server: the authorization code exchange (and refresh) failed with
  "invalid_grant / expired code" (HTTP 400) whenever the server's PHP timezone was not UTC.
  `CodeStore`/`RefreshStore` compared the expiry (stored in UTC) via `strtotime()`, which
  interpreted it in the local timezone → offset → codes seen as expired at the very moment of
  creation. The comparison is now done in UTC via `Factory::getDate()->toUnix()`. Affected any
  non-UTC site (the MCP connection failed after consent).

## 1.0.0-beta3 - 2026-08-24
### Added
- MCP server rate limiting (per identity, configurable window): protects availability
  (runaway client, leaked token) — HTTP 429 + Retry-After.
- Emergency stop: reversible global lock (every request refused, 503), in one click or via
  the Options.
- Global OAuth access revocation (hard kill): all issued OAuth tokens are invalidated, every
  client must re-authenticate.
- Enriched "Plugins and security" view: rate-limit settings and incident-response buttons;
  actions also save the form.
### Fixed
- Logo link (hidden "external link" icon).

## 1.0.0-beta2 - 2026-08-24
### Added
- Admin themes: 7 moods (3 dark, 3 light + Normal), extensible by simply dropping a CSS file;
  clickable logo, adapts to Joomla's dark mode, mobile responsive.
- OAuth `.well-known` discovery served by a bundled system plugin (socket-less nginx rule) —
  portable to any server.
- ACL enforced: component access (core.manage); Security + Options changes (core.admin).
- Settings view: Options button exposed, system plugin status, socket-less server directives.
### Fixed
- Dark-mode contrasts (badges, switches, counter tiles), card radii, spacings.

## 1.0.0-beta1 - 2026-08-23
### Added
- First public (beta) release: full package bundling the MCP engine and all tool plugins
  (free and paid).
- Reordering tools: reorder_article, reorder_article_field (Content), reorder_module
  (Modules), reorder_menu_item and reorder_menu (Menus).
- "Plugins and security" view: per-tool enablement (No/Yes), global read-only switch, counter
  tiles.
- List pagination (offset/limit) on the list tools.
- MCP Resources (recent articles, read-only) and guided Prompts (writing, SEO audit,
  translation).
### Fixed
- OAuth `scope` column widened to VARCHAR(1024) (18 scopes exceeded the 255 limit).

## 0.3.0 - 2026-08-22
### Added
- Pluggable architecture: the component is a pure engine (MCP transport + OAuth + tool
  registry), all tools come from plugins in the `sensomcp` group.
- Bundled free plugins: Content (articles, custom fields, categories, tags), Media (library),
  Site (get_site_info, access levels, installed components).
- Dashboard (statistics, recent requests, graph) and Settings screen (server diagnostics,
  directives, client config, .mcpb export).
- Granular OAuth scopes with per-checkbox consent.
### Fixed
- Deleting categories/tags: silent false success (PHP reference on publish/delete).

## 0.2.0 - 2026-08-19
### Added
- OAuth 2.1 authorization server (for claude.ai web): DCR, PKCE S256, refresh with rotation,
  .well-known metadata.

## 0.1.0 - 2026-08-19
### Added
- MCP server (JSON-RPC 2.0, stateless HTTP transport) exposed through the Joomla API.
- Authentication via the native Joomla API token.
