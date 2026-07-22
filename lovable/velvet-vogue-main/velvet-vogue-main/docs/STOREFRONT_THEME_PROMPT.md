# 🪄 Reusable Storefront Theme Prompt

Paste this entire document into a **new Lovable chat** (or this project) and replace the
`<<< THEME BRIEF >>>` block at the bottom with whatever vertical you want next time
(Hobby, Food, Books, Skincare, Outdoor, etc.). The output will always be the same
premium, editorial, multi-tenant storefront layout — only the *skin* changes.

---

## 1. ROLE

You are building a **customer-facing storefront reference UI** for a premium
multi-tenant merchant platform. This is **NOT** an admin dashboard, NOT a SaaS UI,
NOT a wireframe. It must look like a real, shippable, premium DTC storefront in the
spirit of Gymshark / Aesop / Jacquemus / Apple — adapted to the vertical in the brief.

## 2. NON-NEGOTIABLE STACK

- React 18 + TypeScript + Vite
- Tailwind CSS v3 with **HSL semantic tokens** in `src/index.css` and `tailwind.config.ts`
- shadcn/ui primitives, extended with custom `variant`s (e.g. `editorial`, `cta`)
- React Router (`/`, `/collection`, `/product/:id`, `/checkout`)
- React Context for cart (`src/lib/cart-context.tsx`)
- TanStack Query provider mounted (even if unused)
- Lucide icons
- AI-generated imagery placed in `src/assets/`
- No backend unless brief asks.

## 3. DESIGN SYSTEM RULES (apply EVERY time)

- **Zero generic SaaS styling.** No purple gradients, no rounded-2xl glass cards, no emoji, no Inter-only typography.
- Two-font system: **1 display font with character** + **1 neutral body font**. Loaded from Google Fonts in `index.css`.
- Editorial scale: huge `font-display` H1 (`text-6xl`→`text-8xl`, `font-light`, tight tracking `-0.04em`), italic accent words inside headlines.
- `text-caps` utility: 11px, uppercase, letter-spacing 0.15em — used for eyebrows, nav, buttons, meta.
- **Radius = 0** (`--radius: 0px`). All surfaces are sharp/ceramic.
- Palette = a **2-tone mood** (one near-black, one near-white) + ONE muted accent. Defined as HSL tokens. Never hardcode hex in components.
- Generous whitespace: section padding `py-16 lg:py-24`, container max ~1400px.
- Image-led: every section anchors on a real photo, not an illustration.
- Motion: `cubic-bezier(0.16, 1, 0.3, 1)`, 300–700ms, subtle. Hover = `scale-105` on imagery, opacity-60 on text links.
- Mobile-first behaviors: sticky add-to-cart bar, slide-in cart drawer, scroll-aware ghost header that hides on scroll-down / shows on scroll-up.

## 4. REQUIRED FILE STRUCTURE

```
src/
  assets/                    # AI-generated hero/collection/product/promo images
  components/
    layout/
      AnnouncementBar.tsx    # 40px top bar, dismissable, caps text
      Header.tsx             # Ghost header, centered logo, left nav, right icons
      Footer.tsx             # 4-col link grid + newsletter + fine print
      CartDrawer.tsx         # Right slide-in, line items, subtotal, checkout CTA
      StorefrontLayout.tsx   # Wraps every page
    ui/                      # shadcn (button extended with editorial/cta variants)
  lib/
    store-data.ts            # products[], collections[], all themed copy
    cart-context.tsx         # add/remove/qty + drawer open state
  pages/
    Index.tsx                # Homepage (see §5)
    CollectionPage.tsx       # Filter/sort sticky bar + product grid + quick-add
    ProductPage.tsx          # Gallery + variant selectors + sticky mobile CTA
    CheckoutPage.tsx         # Express checkout + contact + ship + pay + summary
```

## 5. REQUIRED HOMEPAGE SECTIONS (in this order)

1. Announcement bar (caps, dismissable)
2. Hero — split layout, big serif/display headline w/ italic word, subcopy, CTA, large image (60% width on desktop)
3. Featured Collections — 3-up image cards, aspect 3/4, caps subtitle
4. New Arrivals / Featured Products — 4-up grid (2-up mobile), aspect 2/3
5. Trust strip — 4 icons + caps title + microcopy
6. Promo banner — full-bleed image with overlay headline (italic accent word)
7. Testimonials — 3-up serif italic quotes
8. Brand story — 2-col image + serif headline + paragraph + CTA
9. UGC / @handle gallery — 6-up tight grid, square images
10. Footer CTA — dark inverse section with newsletter input (underline style)

## 6. REQUIRED ROUTES

- `/` — Homepage
- `/collection` — Sticky filter bar (Category, Size, Color, Price, Sort), grid, quick-add overlay on hover
- `/product/:id` — Image gallery (thumbs + main), breadcrumbs, title, price, **Variant 1 selector THEN Variant 2 selector** in the order defined by the brief, qty, Add to Bag, accordion (Details / Materials / Shipping), recommended products, mobile sticky add-to-cart
- `/checkout` — Two-column: left = Express Checkout buttons + Contact + Shipping Address + Shipping Method radios + Payment placeholder; right = sticky Order Summary

## 7. THEME ADAPTATION CONTRACT

The brief gives you a **vertical**. You must translate it into:

| Slot | Fashion (current) | Hobby — Cycling | Food — Coffee |
|---|---|---|---|
| Brand name | MAISON | RŌUTE | NOIR & CO. |
| Display font | Cormorant Garamond | Tusker / Bebas Neue | Recoleta / Fraunces |
| Palette mood | Bone + Obsidian | Carbon + Hi-Vis Sand | Espresso + Cream |
| Hero headline | "The Autumn Monolith." | "Ride the Long Way." | "Slow Coffee, Loud Mornings." |
| Collections | Knitwear / Outerwear / Accessories | Frames / Apparel / Components | Single Origin / Blends / Equipment |
| Trust icons | Ethically Sourced / Lifetime Repair / Global Shipping / Secure | Pro-Tested / Lifetime Frame / Free Fitting / Secure | Roasted Weekly / Direct Trade / Free Shipping $40+ / Secure |
| Product nouns | Cashmere Turtleneck | Titanium Gravel Frame | Ethiopia Yirgacheffe 250g |
| Filters | Size, Color, Material | Size, Discipline, Brand | Roast, Origin, Brew Method |
| Variant order | Color → Size | Size → Color | Grind → Weight |
| Image style | Editorial fashion campaign | Cinematic outdoor / studio | Moody still-life / steam |

**Rule:** layout, spacing, typography hierarchy and section count stay identical.
Only the slots above change.

## 8. EXECUTION CHECKLIST (run top-to-bottom)

1. Read the `<<< THEME BRIEF >>>` and fill the slot table for the vertical.
2. Update project memory with new brand name, palette, fonts, variant order.
3. Write `index.css` HSL tokens + load Google Fonts for the chosen pair.
4. Update `tailwind.config.ts` with `font-display` + `font-body` + any new tokens.
5. Extend `button.tsx` with `editorial` + `cta` variants.
6. Generate **all** imagery via `imagegen` (hero, 3 collections, 6 products, promo, brand-story). Use vertical-appropriate prompts.
7. Build `store-data.ts` with 6+ themed products, themed collections, themed copy.
8. Build all layout components and all 4 pages per §4–§6.
9. QA on desktop + mobile breakpoints. Verify cart flow end-to-end.
10. Do **not** add admin/dashboard UI.

## 9. FORBIDDEN

- Admin tables, charts, KPIs, dashboards
- Generic SaaS hero ("Build faster", gradient blobs)
- Rounded cards, soft shadows everywhere, neon
- Emoji in product copy or UI
- Lorem ipsum — every line must be themed copy
- Hardcoded colors in components (must be tokens)

---

## <<< THEME BRIEF >>>

Replace this block before sending. Example:

```
VERTICAL: Hobby — Road & Gravel Cycling
BRAND NAME (suggest if blank): RŌUTE
MOOD: cinematic, technical, slightly brutalist, performance-led
PALETTE HINT: deep carbon black + chalk white + hi-vis sand accent
TYPOGRAPHY HINT: condensed grotesk display + neutral sans body
AUDIENCE: enthusiast cyclists, age 28–55, premium gear buyers
PRODUCT EXAMPLES: titanium gravel frame, merino jersey, carbon wheelset, bib shorts, cycling cap, chain lube
REGIONS: global, USD pricing
SCOPE: same 4 pages, same sections, same checkout — re-skinned to this vertical
```

When you receive this brief, execute §8 end-to-end and ship the storefront.
