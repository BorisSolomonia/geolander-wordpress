# SEO plugin configuration access

Plugin installation (`glc_manage_plugins`) and plugin configuration are separate permissions. Rank Math uses `rank_math_general`, `rank_math_titles`, `rank_math_sitemap` and its other feature capabilities. Its menu bootstrap also requires an assigned role containing at least one Rank Math capability; per-account capability grants alone do not register the parent menu.

Authorized plugin managers also see an explicit Settings link on Rank Math's row in Plugins, targeting General Settings. An existing equivalent link is kept without duplication.

The designated SEO account retains its content-editor role and has an additional `glc_seo_manager` role with SEO feature permissions. Existing shared roles are unchanged. WordPress account administration, bookings and business settings are not added by this role.

Rank Math also hides its menus until optional account onboarding is completed or skipped. Persisting `rank_math_registration_skip` activates its frontend SEO output as well. The project already generates titles, descriptions, canonicals, hreflang and JSON-LD. `GLC_Plugin_Management` therefore opens the optional account gate only for admin bootstrap and Rank Math's REST namespace, on an opted-in host. This filter registers before other plugin files initialize. Native WordPress and Rank Math capabilities still authorize the actual screens and save operations; initialization grants no capabilities. The flag is not persisted and public SEO output stays unchanged.

Verification covers the actual authenticated General Settings, Titles & Meta and Sitemap pages, their save permission checks, unchanged public SEO output and unchanged existing SEO settings. The standalone regression is `tests/plugin-settings-access.php`.

Rank Math can flush rewrite rules during admin initialization. The compatibility filter keeps existing `^wp-sitemap` rules before Rank Math's broad `*-sitemap.xml` pattern, retaining every route and target. Otherwise `/wp-sitemap.xml` matches Rank Math's pattern while its public renderer is inactive and returns HTML instead of the core sitemap index.
