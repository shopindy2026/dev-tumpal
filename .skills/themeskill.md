# Storefront Theme Skill

Use this when creating, importing, activating, or refining storefront themes and the live theme customizer.

## Core Rule

Every theme must bring its own visual defaults. Do not use generic platform colors, fonts, spacing, or placeholder visuals as the default for a new theme.

When a merchant selects a theme, the first experience should feel like that theme out of the box:

- Theme-native primary color
- Theme-native secondary/accent color
- Theme-native background color
- Theme-native font choices
- Theme-native section order and demo copy
- Theme-native image mood/placeholders
- Theme-native button shape and visual rhythm

Code, database columns, enum keys, and payload keys stay in English. Merchant-facing UI copy should be Bahasa Indonesia.

## Imported Theme Demo Data Contract

When a theme is imported or generated from Lovable, the imported theme output is the demo source of truth.

- The imported theme's images, text, colors, fonts, layout, and component defaults become the official preset demo data.
- The imported theme's component structure, interaction model, and UX behavior are also source of truth.
- Before implementing or changing a theme feature, inspect the uploaded theme source and preserve its intent.
- Store theme defaults must be stored in backend preset sections and global settings, not hidden only in React components.
- The storefront preview, live storefront, and theme editor must read the same section data and show the same result.
- If a merchant has saved data for a field, render that merchant data.
- If a merchant has not saved data for a field, fallback to the imported theme demo data for that same field.
- Do not fallback to generic platform copy, invented placeholder copy, generated replacement images, or new hardcoded content that was not part of the imported theme.
- Do not create React-only compatibility fallbacks that display content different from what the editor stores.
- Every visible section field must be editable when it is merchant-facing: text, image, CTA, item title, item helper text, icon, collection/product source, and visibility.

React may control layout, interaction, animation, and styling. It must not secretly become the source of merchant-facing content.

## Uploaded Theme Fidelity Contract

Never replace uploaded theme behavior with homemade storefront UI.

- Do not convert uploaded React theme interactions into custom Blade, raw HTML, or full-page form-submit experiences.
- Do not invent new cart drawers, product cards, section layouts, sliders, buttons, modals, tabs, or animation behavior when the uploaded theme already provides them.
- If the uploaded theme uses React context, hooks, stateful drawers, client-side controls, or async-feeling interactions, preserve that pattern and connect it to the backend.
- Backend integration should be a bridge into the uploaded theme behavior, not a replacement for the uploaded theme behavior.
- HTML forms are allowed only when the uploaded theme itself uses that interaction or when explicitly approved as a non-primary fallback. They must not be the primary UX for premium theme interactions.
- For cart behavior specifically: use the uploaded theme's drawer/context-style interaction as the UX reference. Backend routes may remain the source of truth, but add-to-cart, quantity changes, and removals should update the drawer without full page refresh when the uploaded theme expects that behavior.
- If an uploaded theme feature cannot be integrated exactly yet, keep the closest faithful version and add a clear TODO instead of inventing a different UX.

## Backend Contract

Theme defaults must be hooked into backend state, not only hardcoded in React/CSS.

For each new theme preset:

- Add the preset key to the backend preset list.
- Add preset sections that match the theme's intended homepage structure.
- Put imported demo text, images, item lists, CTA labels, and section-specific defaults into the backend preset section data.
- Add theme-native global style defaults for `primary_color`, `accent_color`, and `background_color`.
- Set sensible defaults for `font_preset`, `button_style`, and `page_width` when the theme needs them.
- Make sure `global_settings_json` stores the merchant's selected values per store.
- Make sure storefront Inertia payload exposes the saved values through `theme.global`.
- Make sure the frontend theme actually consumes those values.

## Theme Activation Behavior

When switching themes:

- If the merchant is still using platform/default colors, replace them with the selected theme's defaults.
- If the merchant already customized colors, preserve their custom colors.
- If an old store has legacy defaults saved, heal those legacy defaults to the active theme palette on `ensureForStore()`.
- Never copy one merchant's theme settings to another merchant.

This means the feature is global, but the data remains per merchant/store.

## Frontend Contract

Frontend themes must use backend-provided global settings intentionally.

- Use `logoUrl` when present and fall back to store name text.
- Use `primaryColor` for strong brand moments such as CTA buttons, active states, cart badges, and checkout actions.
- Use `accentColor` for softer editorial moments such as subtle surfaces, labels, dividers, or decorative emphasis.
- Use `backgroundColor` carefully as the page or shell background.
- Avoid letting merchant colors repaint the entire premium theme in a way that destroys its design identity.
- Keep theme-native visual fallbacks only for non-content rendering safety, such as an image component avoiding a broken box.
- Do not use React fallback strings or images as the canonical demo content for editable sections.

## Theme URL And Asset Security

Every new or imported storefront theme must treat merchant/theme URLs as unsafe until sanitized.

- Any dynamic `href` from theme settings, menus, products, collections, pages, or backend payloads must go through `safeStorefrontHref()`.
- Any dynamic image `src` from theme settings, uploaded media, products, collections, pages, or backend payloads must go through `safeStorefrontImageUrl()`.
- Hardcoded internal links such as `/cart`, `/checkout`, `/collections`, and static bundled theme assets can be rendered directly.
- Do not render merchant-controlled URLs directly into `href` or `src`, even when backend validation exists.
- Do not allow protocol-relative URLs like `//evil.example`, `javascript:`, `data:`, or non-http schemes.
- If a theme needs raw HTML, sanitize it on the backend before it reaches React or Blade.

## Live Customizer Contract

Global theme settings in the editor must reflect the active theme defaults.

- The color inputs should start from the active theme palette, not from a generic platform default.
- Logo should use upload UI, not raw URL text input.
- Unsaved global setting changes should update the preview immediately.
- Saving/publishing should persist the same `global_settings_json` values that the preview used.

## Required Tests

Before finishing theme work, add or update tests that prove:

- New preset can be activated and resolved to the correct storefront theme.
- Preset activation applies selected theme colors when current colors are only defaults.
- Preset activation preserves merchant-customized colors.
- Existing stores with legacy default colors are healed to the active theme palette.
- Imported demo section data is stored in backend preset sections, not only in React fallback props.
- The theme editor and storefront render the same section values for editable content.
- Saving an editable field persists the value that the storefront renders.
- Storefront payload exposes `theme.global` values.
- Frontend source consumes the relevant global values, especially logo and brand colors.
- Frontend source sanitizes dynamic links and images with `safeStorefrontHref()` and `safeStorefrontImageUrl()`.

## Avoid

- Do not add a theme that visually depends on `#F59E0B` or another platform default unless that is truly the theme's own palette.
- Do not hardcode theme visuals only in React/CSS while the backend still stores unrelated defaults.
- Do not hardcode merchant-facing demo copy or demo image choices only in React.
- Do not make all themes share one generic color/font default.
- Do not overwrite merchant custom colors during theme activation.
- Do not store or render uploaded theme assets outside the current store scope.
- Do not accept a new theme if merchant-controlled URLs are rendered directly into `href` or `src`.
