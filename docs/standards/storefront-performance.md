# Storefront Performance Standard

## Purpose
All customer-facing storefront themes must feel lightweight, fast, and smooth while still looking premium.

A storefront theme is not accepted if it is visually attractive but feels heavy during browsing or scrolling.

---

## Core Rule
Storefront themes must optimize for:

- premium visual quality
- mobile-first usability
- lightweight scrolling
- fast perceived performance

Performance is part of UX, not a later afterthought.

---

## Required Principles

### 1. Lightweight Layout
- keep DOM structure reasonably shallow
- avoid unnecessary wrappers/cards/containers
- avoid building pages that feel visually dense or technically heavy

### 2. Image Discipline
- lazy load non-critical images
- use smaller images for lists/grids/thumbnails
- define image dimensions or aspect-ratio to reduce layout shift
- do not use full-size assets where smaller display assets are enough

### 3. Sticky UI Restraint
- only keep sticky elements that strongly improve UX
- do not stack multiple sticky layers unless clearly justified
- sticky bars must feel helpful, not heavy

### 4. Visual Restraint
- avoid excessive shadows, blur, glassmorphism, and decorative effects
- avoid expensive animations and parallax behavior
- premium should come from hierarchy, spacing, and restraint

### 5. Mobile Performance
- storefront must feel smooth on mobile, not merely responsive
- CTAs and controls must be thumb-friendly
- list/product/cart/checkout flows must remain clear and lightweight

### 6. Shared Layout Efficiency
- shared layout components should be efficient because they affect every storefront page
- common header/footer wrappers should not introduce avoidable heaviness

---

## Not Acceptable
A storefront theme fails this standard if:

- scrolling feels heavy across most pages
- images cause obvious layout shift
- multiple sticky layers make pages feel sluggish
- decorative effects noticeably reduce smoothness
- the page feels like a visually polished but technically heavy experience

---

## Review Checklist
Before accepting a storefront milestone or theme refinement, verify:

1. Does the homepage scroll smoothly?
2. Do collection/list pages remain light while browsing?
3. Does the product page remain smooth with gallery + sticky CTA?
4. Do cart and checkout remain lightweight?
5. Are non-critical images lazy-loaded?
6. Are sticky elements limited and useful?
7. Is premium achieved without heavy visual effects?

If several answers are “no,” the storefront needs a performance polish pass before acceptance.
