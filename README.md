# ICC Webmaster Settings plugin for YOURLS

One YOURLS plugin for the site identity and for Single Sign-On: change the logo,
title, page footer, custom CSS and favicon lines, add reCAPTCHA v3 and 2FA,
configure per-domain/page redirects, and sign in through any OpenID Connect
provider.

Version 4 merges **ICC OpenID Connect Client** into **ICC Webmaster Settings**.
The plugin folder, the admin menu entries and every option key stay the same, so
an existing installation upgrades in place (see [Upgrading from two plugins](#upgrading-from-two-plugins)).

<!-- buttons -->
[![Stars](https://img.shields.io/github/stars/ivancarlosti/yourlsiccwebmastersettings?label=⭐%20Stars&color=gold&style=flat)](https://github.com/ivancarlosti/yourlsiccwebmastersettings/stargazers)
[![Watchers](https://img.shields.io/github/watchers/ivancarlosti/yourlsiccwebmastersettings?label=Watchers&style=flat&color=red)](https://github.com/sponsors/ivancarlosti)
[![Forks](https://img.shields.io/github/forks/ivancarlosti/yourlsiccwebmastersettings?label=Forks&style=flat&color=ff69b4)](https://github.com/sponsors/ivancarlosti)
[![Downloads](https://img.shields.io/github/downloads/ivancarlosti/yourlsiccwebmastersettings/total?label=Downloads&color=success)](https://github.com/ivancarlosti/yourlsiccwebmastersettings/releases)
[![GitHub commit activity](https://img.shields.io/github/commit-activity/m/ivancarlosti/yourlsiccwebmastersettings?label=Activity)](https://github.com/ivancarlosti/yourlsiccwebmastersettings/pulse)
[![GitHub Issues](https://img.shields.io/github/issues/ivancarlosti/yourlsiccwebmastersettings?label=Issues&color=orange)](https://github.com/ivancarlosti/yourlsiccwebmastersettings/issues)  
[![License](https://img.shields.io/github/license/ivancarlosti/yourlsiccwebmastersettings?label=License)](LICENSE)
[![GitHub last commit](https://img.shields.io/github/last-commit/ivancarlosti/yourlsiccwebmastersettings?label=Last%20Commit)](https://github.com/ivancarlosti/yourlsiccwebmastersettings/commits)
[![Security](https://img.shields.io/badge/Security-View%20Here-purple)](https://github.com/ivancarlosti/yourlsiccwebmastersettings/security)
[![Code of Conduct](https://img.shields.io/badge/Code%20of%20Conduct-2.1-4baaaa)](https://github.com/ivancarlosti/yourlsiccwebmastersettings?tab=coc-ov-file)
<!-- endbuttons -->

## Features

**Webmaster Settings**

* Custom logo, title, footer text, custom CSS and favicon lines
* reCAPTCHA v3 on the password login form
* Two-factor authentication (TOTP) for the YOURLS account
* Meta refresh redirects (keyword prefix), forced 302 redirects and per-domain/page redirects
* Remove the Share button, allow `-`/`_` in keywords, force lowercase keywords and accept extra protocols

**OpenID Connect**

* Authorization Code Flow against any compliant provider (Keycloak, Entra ID, Google, Auth0, Okta, ...)
* Login button on the YOURLS login screen, "button only" mode (no password form and no other login field, e.g. 2FA) or automatic SSO redirection
* Hardened flow: the `state` is single use, time limited and bound to the browser that started the login; optional **PKCE (S256)**
* **ID token signature verification** with the provider JWKS (RS256, RS384, RS512, ES256, ES384, ES512) plus `iss`, `aud`, `azp`, `exp`, `iat`, `nbf`, `nonce` and `acr` validation
* **Single logout**: the YOURLS logout link also ends the identity provider session
* Email domain restriction, configurable claim mapping and a debug log with a viewer
* **No callback URL to configure**: the callback is a URL YOURLS itself serves, with a built-in **Test callback URL** check
* No third party libraries: JWT/JWKS validation uses `ext-openssl` only

## Instructions

* Download the release ZIP `icc-webmaster-settings.zip`
* Extract it into the YOURLS path `/user/plugins` — the archive unpacks the folder `icc-webmaster-settings` containing `plugin.php`, `manifest.json`, `authenticator.php` and the `includes` folder
* Activate the plugin in `/admin/plugins.php`
* Open **Webmaster Settings** for the branding, security and redirect options
* Open **OpenID Connect** for Single Sign-On

## OpenID Connect setup (Keycloak example)

1. Keycloak admin console » **Clients** » **Create client**
    * Client type `OpenID Connect`, Client authentication **On** (confidential client), Standard flow **On**
    * **Valid redirect URIs**: the Redirect URI displayed by the plugin, e.g. `https://sho.rt/admin/index.php?icc_oidc=callback` (a wildcard such as `https://sho.rt/*` works too)
    * **Valid post logout redirect URIs**: the Post logout redirect URI displayed by the plugin, e.g. `https://sho.rt/admin/index.php`
    * Web origins: leave empty
2. Copy the **Client secret** from the *Credentials* tab into the plugin settings
3. Keep the default `email` client scope enabled so the email claim (and the domain restriction) works
4. Discovery URL: `https://sso.example.com/realms/<realm>/.well-known/openid-configuration`
5. Issuer: `https://sso.example.com/realms/<realm>` (the discovery import fills it in)

The same procedure applies to Entra ID, Google, Auth0, Okta and other providers:
create a confidential web client, register the redirect URI and paste the
discovery URL.

### Settings

| Setting | Description |
|---|---|
| Login Type | `button` (button on the login form), `button_only` (button only, every other login field hidden), `auto` (redirect straight to the identity provider) |
| Login Button Text / Logo URL | Text and optional image of the SSO button |
| Client ID / Client Secret | Credentials of the confidential client registered at the provider |
| OpenID Scope | Space separated scopes, default `openid profile email` |
| Login / Token / Userinfo / Logout / JWKS Endpoint URL | Endpoints of the provider (filled in by the discovery import) |
| Issuer | Expected `iss` claim; derived from the login endpoint when empty |
| JWKS Cache TTL | How long signing keys are cached (default 3600 seconds) |
| ACR Values | Optional authentication context requested from the provider |
| Use PKCE (S256) | Sends a PKCE code challenge with every login (recommended; leave it off only if the provider rejects `code_challenge`) |
| HTTP Request Timeout | Timeout for provider requests (default 5 seconds) |
| Disable SSL Verify | Development only: ignored unless `YOURLS_DEBUG` is on |
| Allow Internal IdP | Allows HTTP and private network endpoints (local development) |
| Identity Key | Claim matched against the YOURLS login from `user/config.php` (`preferred_username`, `sub`, `email`, or a nested path) |
| Nickname Key / Email Formatting / Display Name Formatting | Claim mapping for the profile data |
| Email Domain Restriction | Space separated allowed domains or full addresses; empty allows all |
| State Time Limit | Lifetime of a login attempt (default 180 seconds) |
| Redirect Back to Origin Page | Return the user to the page they started from |
| Redirect to IdP on logout | Ends the identity provider session when logging out |
| Enable Logging / Log Limit | Keep a debug log (with viewer) and how many entries to keep |

YOURLS is a single account system, so the plugin never creates users: the
OpenID Connect identity is matched to the login name of a user from
`user/config.php`, and a single configured user is used when the claim does not
match. The last identity used for each user is listed on the plugin page and can
be forgotten there.

### Configuration constants

Any setting can be forced from `user/config.php` (constant values win over stored
settings and are shown read-only in the admin page):

```php
define( 'OIDC_CLIENT_ID', 'yourls' );
define( 'OIDC_CLIENT_SECRET', 'your-client-secret' );
define( 'OIDC_ENDPOINT_LOGIN_URL', 'https://sso.example.com/realms/myrealm/protocol/openid-connect/auth' );
define( 'OIDC_ENDPOINT_TOKEN_URL', 'https://sso.example.com/realms/myrealm/protocol/openid-connect/token' );
define( 'OIDC_ENDPOINT_USERINFO_URL', 'https://sso.example.com/realms/myrealm/protocol/openid-connect/userinfo' );
define( 'OIDC_ENDPOINT_JWKS_URL', 'https://sso.example.com/realms/myrealm/protocol/openid-connect/certs' );
define( 'OIDC_ISSUER', 'https://sso.example.com/realms/myrealm' );
define( 'OIDC_LOGIN_TYPE', 'auto' );
define( 'OIDC_ENABLE_PKCE', 1 );
define( 'OIDC_EMAIL_DOMAIN_RESTRICTION', 'example.com partner.org' );
define( 'OIDC_REDIRECT_URI', 'https://sho.rt/yourls-loader.php?icc_oidc=callback' ); // only when the default callback URL cannot be used
```

### How it works

1. The user is sent to the provider authorization endpoint with a random `state`
   and `nonce` (single use, time limited, bound to the browser) plus, when
   *Use PKCE* is enabled, a `code_challenge` and its verifier.
2. The provider returns an authorization code to
   `https://your-yourls/admin/index.php?icc_oidc=callback` (or to
   `OIDC_REDIRECT_URI` when it is defined), which the plugin handles *before*
   YOURLS runs its own authentication.
3. The code is exchanged for tokens; the ID token signature is verified against
   the provider JWKS (cached, refreshed on key rotation) and its claims are
   validated (`iss`, `aud`, `azp`, `exp`, `iat`, `nbf`, `nonce`, `acr`).
4. `userinfo` is requested when configured, and its subject must match the ID token.
5. The identity is mapped to a YOURLS user from `user/config.php`: no account is
   ever created, and an unlinked identity is refused when several users exist.
6. YOURLS' own session cookie is stored, so the rest of YOURLS works unchanged.

Plugins can hook into the flow: `icc_oidc_authentication_url_params`,
`icc_oidc_login_button_text`, `icc_oidc_logout_link_text`,
`icc_oidc_error_needs_logout`, `icc_oidc_button_only_keep_ids`,
`icc_oidc_user_login_test`, `icc_oidc_redirect_after_login`,
`icc_oidc_user_update`, `icc_oidc_update_user_using_current_claim`,
`icc_oidc_before_login`, `icc_oidc_user_logged_in`, `icc_oidc_login_error`,
`icc_oidc_logout`.

### Notes and limitations

* In *button only* mode only the SSO button and the login notices are shown:
  every other field block is hidden, including the **2FA Token** field added by
  Webmaster Settings. SSO logins store the YOURLS cookie directly and never go
  through `yourls_is_valid_user()`, so the token is neither checked nor needed. A
  block that must stay visible can be kept with the
  `icc_oidc_button_only_keep_ids` filter (field ids).
* A refused identity is a dead end without a way out: the login screen shows the
  reason **and a "Log out of Single Sign-On and use another account" link**, which
  ends the provider session.
* Refresh tokens are not used: YOURLS keeps its own session cookie, so the last
  ID token is stored only to be sent as `id_token_hint` on logout.
* HTTPS is required in production, and the provider endpoints must be reachable
  over the public internet unless *Allow Internal IdP* is enabled.
* The callback has to be answered by YOURLS itself, which is why the plugin uses
  a YOURLS served URL by default. If `/admin/` is protected by extra
  authentication, define `OIDC_REDIRECT_URI` with another URL YOURLS serves.

## Domain & Page Redirects

A single YOURLS installation can serve several domains. This feature redirects the root page of each domain (and any page YOURLS cannot resolve as a short URL) to a URL of your choice, with a selectable HTTP code.

Enable it in **Webmaster Settings → Domain & Page Redirect Settings**, choose the default HTTP code (301 or 302) and add one rule per line:

```text
# domain[/path]        target-url                    [301|302]
example-a.com           https://example-a.com/
example-b.net           https://example-b.com/        301
example-a.com/promo     https://example-a.com/promo
example-b.net/blog/*    https://blog.example.com/
*                       https://main.example.com/
```

* `example-a.com` (no path, or `/`) redirects only the domain root.
* `example-a.com/promo` redirects that exact path; a trailing `*` turns it into a prefix match, so `example-b.net/blog/*` also matches `/blog/` and `/blog/post-1`.
* `*` as the domain matches every domain, so `* https://main.example.com/` redirects the root of all domains that have no more specific rule above it.
* The optional third column (`301` or `302`) overrides the default HTTP code for that rule.
* Lines starting with `#` are comments and blank lines are ignored. Rules are evaluated top to bottom and the first match wins: put specific domains before the `*` catch-all.
* `example.com` and `www.example.com` are treated as the same host.
* Redirects are only evaluated for requests YOURLS cannot resolve, so existing short URLs, admin pages and other YOURLS pages are never affected.
* A rule pointing to the same scheme, host and path it was requested from is skipped to prevent redirect loops (HTTP to HTTPS upgrades of the same page still work).
* Redirects issued here keep their configured HTTP code even when **Force 302 Redirect** is enabled.
* A request to the domain root (`/`) is handed to the plugin by a small `index.php` that the plugin manages in the YOURLS root: see *Redirecting the domain root* below.

### Redirecting the domain root (`/`)

YOURLS ships no `index.php` in its root, and both the recommended `.htaccess` rules and the nginx configuration documented by YOURLS skip the bare `/` request because it maps to an existing directory. A request to `https://your.domain/` is therefore answered by the web server itself — usually with a **403 Forbidden** — and never reaches YOURLS, so no rule can be applied to it.

To solve this, the plugin manages a small `index.php` in the YOURLS root that hands `/` over to it:

* It is created when you save the settings with the feature enabled, and when the plugin is activated while the feature is already enabled.
* It is never written over an existing `index.php`: when the file exists and was not generated by this plugin, it is left untouched and a warning is shown on the settings page.
* It is removed when you disable the feature or deactivate the plugin, and it carries an `ICC Webmaster Settings` marker, so a foreign `index.php` is never deleted either.
* If the plugin is not active while the file is still there, the file answers with a 404 instead of entering a redirect loop.
* Deleting the file is harmless: it is recreated the next time you save the settings.

When no rule matches the domain root, the plugin answers with a 404 instead of redirecting `/` to `YOURLS_SITE` (which would be an endless loop).

If the plugin cannot write to the YOURLS root (read-only file system, restrictive permissions) the settings page tells you, and you can create the file yourself with this content:

```php
<?php
// index.php in the YOURLS root
require_once __DIR__ . '/includes/load-yourls.php';

if (function_exists('icc_domain_redirect_handle_root')) {
    icc_domain_redirect_handle_root();
}

yourls_die(yourls__('Not found'), yourls__('Page not found'), 404);
```

A plain web server redirect for the root also works, for example `Redirect 301 / https://example.com/` in Apache or `location = / { return 301 https://example.com/; }` in nginx, but it applies to every domain served by the installation.

## Upgrading from two plugins

Version 4 replaces the standalone **ICC OpenID Connect Client** plugin. The
install path and every option key are unchanged:

1. Deactivate **ICC Webmaster Settings** and **ICC OpenID Connect Client** in `/admin/plugins.php`.
2. Replace the `user/plugins/icc-webmaster-settings` folder with the new release ZIP (same folder name).
3. Deactivate and delete the `icc-openid-connect-client` folder if it is still present.
4. Activate **ICC Webmaster Settings** again and confirm that both **Webmaster Settings** and **OpenID Connect** appear in the admin menu.
5. No settings migration is needed: `icc_*`, `icc_oidc_*` and the unprefixed favicon keys are read as before. The OpenID Connect identities, logs and redirect URI notes are kept.

If the standalone plugin is still active, the merged plugin skips its OpenID
page and authentication hooks (so there are no duplicate menus or duplicate
login hooks) and shows an admin notice asking you to deactivate the standalone
plugin. The domain-root `index.php` marker stays `ICC Webmaster Settings`.

## Updating

The plugin checks
`https://api.github.com/repos/ivancarlosti/yourlsiccwebmastersettings/releases/latest`
and shows an admin notice when a newer release exists. The notice links to the
release notes and to the `icc-webmaster-settings.zip` asset, and can be dismissed
until the next release.

* The lookup is cached for 12 hours; after a failed request the plugin waits one
  hour before trying again (the unauthenticated GitHub API limit is 60 requests
  per hour per IP).
* **Check for updates** on either settings page flushes the cache and looks again.
* The check is **notify only**: YOURLS has no plugin upgrade pipeline, so the
  plugin never downloads, extracts or overwrites its own files. Download the ZIP
  and replace the folder by hand.

## Requirements

* YOURLS 1.10+ (tested with YOURLS 1.10.x)
* PHP 8.2+ with `ext-openssl` (declared in the plugin header and `composer.json`)
* HTTPS in production

Webmaster Settings used to accept older PHP versions. The unified plugin follows
OpenID Connect's PHP 8.2 floor; on an older PHP version both plugin pages explain
the requirement and no feature runs.

## Testing

```bash
find . -name '*.php' -not -path './.git/*' -exec php -l {} \;
php tests/validate-plugin-layout.php
php tests/security-login-flow.php
php tests/github-updater.php
```

`.github/workflows/tests.yml` runs the four commands on PHP 8.2, 8.3 and 8.4 for
every push and pull request. The layout guard checks that YOURLS sees one
`Plugin Name:` header, both admin pages with their historic slugs, one release
version and one minimum PHP version.

## Screenshots

### Webmaster Settings

<img width="2040" height="1542" alt="Webmaster Settings: logo, title, footer, custom CSS, favicon, reCAPTCHA and meta redirect options" src="docs/screenshots/webmaster-settings.png" />

<img width="2040" height="1270" alt="Webmaster Settings: redirect code, domain and page redirects, interface options and 2FA" src="docs/screenshots/webmaster-settings-advanced.png" />

### OpenID Connect

<img width="2040" height="1831" alt="OpenID Connect: quick setup and client settings" src="docs/screenshots/openid-connect.png" />

<img width="2040" height="970" alt="OpenID Connect: user, authorization and log settings" src="docs/screenshots/openid-connect-advanced.png" />

## CSS snippet suggestion

```
#footer p a {
    background: none !important;
    padding-left: 0px !important;
}

input {
    font-family: Verdana, Arial;
    font-size: 10px;
    color: #595441;
    background-color: #FFFFFF;
    border: 1px solid #88c0eb;
    margin: 1px;
}

#error-message {
    padding: 10px;
}
```

<!-- footer -->
---

## 🧑‍💻 Consulting and technical support
* For personal support and queries, please submit a new issue to have it addressed.
* For commercial related questions, please [**contact me**][ivancarlos] for consulting costs.

[cc]: https://docs.github.com/en/communities/setting-up-your-project-for-healthy-contributions/adding-a-code-of-conduct-to-your-project
[contributing]: https://docs.github.com/en/articles/setting-guidelines-for-repository-contributors
[security]: https://docs.github.com/en/code-security/getting-started/adding-a-security-policy-to-your-repository
[support]: https://docs.github.com/en/articles/adding-support-resources-to-your-project
[it]: https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/configuring-issue-templates-for-your-repository#configuring-the-template-chooser
[prt]: https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/creating-a-pull-request-template-for-your-repository
[funding]: https://docs.github.com/en/articles/displaying-a-sponsor-button-in-your-repository
[ivancarlos]: https://ivancarlos.me
