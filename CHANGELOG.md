## [4.0.0](https://github.com/ivancarlosti/yourlsiccwebmastersettings/compare/v3.4.1...v4.0.0) (2026-12-11)

### Features

* absorb ICC OpenID Connect Client into ICC Webmaster Settings (same folder, same admin pages, same option keys)
* add a notify-only GitHub release checker with an admin notice and a Check for updates link
* require PHP 8.2 (the OpenID Connect floor) and add a layout guard for one header and two plugin pages

### Notes

* Upgrading from two plugins: deactivate and delete `icc-openid-connect-client` after installing this release. A dual-load guard prevents duplicate menus and authentication hooks while both are active.

## [3.4.1](https://github.com/ivancarlosti/yourlsiccwebmastersettings/compare/v3.4.0...v3.4.1) (2026-11-30)
