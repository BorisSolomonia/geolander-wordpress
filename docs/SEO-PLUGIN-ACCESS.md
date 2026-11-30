# SEO plugin configuration access

Plugin installation (`glc_manage_plugins`) and plugin configuration are separate permissions. Rank Math uses `rank_math_general`, `rank_math_titles`, `rank_math_sitemap` and its other feature capabilities. Its menu bootstrap also requires an assigned role containing at least one Rank Math capability; per-account capability grants alone do not register the parent menu.

Authorized plugin managers also see an explicit Settings link on Rank Math's row in Plugins, targeting General Settings. An existing equivalent link is kept without duplication.

The designated SEO account retains its content-editor role and has an additional `glc_seo_manager` role with SEO feature permissions. Existing shared roles are unchanged. WordPress account administration, bookings and business settings are not added by this role.

Rank Math also hides its menus until optional account onboarding is completed or skipped. Persisting `rank_math_registration_skip` activates its frontend SEO output as well. The project already generates titles, descriptions, canonicals, hreflang and JSON-LD. `GLC_Plugin_Management` therefore permits skipping the account gate only in admin requests for an opted-in plugin manager or owner who also has Rank Math settings access. It does not persist the flag or change public SEO output.

Verification covers the actual authenticated General Settings, Titles & Meta and Sitemap pages, their save permission checks, unchanged public SEO output and unchanged existing SEO settings. The standalone regression is `tests/plugin-settings-access.php`.
