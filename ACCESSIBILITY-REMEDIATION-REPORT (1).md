# Accessibility remediation and verification report — manojpareek.in

Date: 17 November 2026  
Scope: 19 HTML pages from the previous SEO bundle (17) and two subsequently created landing pages. Server-side PHP, member area, downloadable PDFs, hosted resources, external links and production environment not supplied or not inspected.

## Standards considered
WCAG 2.1 AA, Guidelines for Indian Government Websites (GIGW), IS 17802 (relevant web/ICT requirements); SEBI digital accessibility circulars and subsequent clarifications/extension (latest dated 30 Oct 2026). These three standards entail more than HTML source checks, and this report is **not a compliance certificate**.

## Testing performed
- Programmatic HTML inspection of every included page for basic landmarks, document headings, image alt presence, form-control naming, link/button naming, duplicate IDs and relative HTML link resolution.
- Code review of existing keyboard navigation scripts (including Escape) and form markup.
- Attempted Chromium/Playwright browser navigation using both local file and localhost HTTP. Both blocked by the execution environment with `ERR_BLOCKED_BY_ADMINISTRATOR`. Accordingly, **no genuine rendered keyboard navigation run or screen-reader test was completed**; automated CSS contrast and interactive behavior not verified.
- No screen-reader software session (NVDA, JAWS, VoiceOver, TalkBack or Orca) was available. Accessible-name static checks are **not** equivalent to screen-reader testing.
- No PDF files were present in provided bundles. Investor Charter and Disclosures have HTML pages, but **original PDFs were not tagged or tested**.

## Remediation applied
- Added programmatic association (`aria-controls`) between the Research dropdown buttons and their submenu panels, and a focus-leave menu-close helper.
- Strengthened focus visibility for keyboard users, reduced-motion behavior, and high-contrast focus indications, without replacing existing styling.
- Added explicit `aria-required` to applicable required text fields while keeping labels and server-side actions unchanged.
- Expanded and updated the accessibility statement to name Dr. Manoj Pareek as nodal officer, point to email/contact channel and grievance escalation, describe alternative accessible HTML documents, and avoid claiming conformance.
- Preserved existing skip links, main landmarks, accessible labels, alternate text, disclosure text, form logic and base64-embedded logos.

## Static scan results after changes
- pages: **19**
- img without alt: **0**
- form controls without names: **0**
- missing headings: **0**
- broken internal html links: **0**
- missing main: **0**
- duplicate ids: **0**
- buttons without names: **0**
- anchors without names: **0**

### Per-page static scan issues

- **about.html**: No issues found by these limited static checks
- **accessibility-statement.html**: No issues found by these limited static checks
- **blog-fcnr-listed-banks.html**: No issues found by these limited static checks
- **blog-how-to-read-a-drhp.html**: No issues found by these limited static checks
- **blog.html**: No issues found by these limited static checks
- **contact.html**: No issues found by these limited static checks
- **disclosures.html**: No issues found by these limited static checks
- **grievance-redressal.html**: No issues found by these limited static checks
- **index.html**: No issues found by these limited static checks
- **indian-equity-research-nri.html**: No issues found by these limited static checks
- **investor-charter.html**: No issues found by these limited static checks
- **kyc.html**: No issues found by these limited static checks
- **methodology.html**: No issues found by these limited static checks
- **model-portfolio.html**: No issues found by these limited static checks
- **privacy-policy.html**: No issues found by these limited static checks
- **research.html**: No issues found by these limited static checks
- **stock-recommendations-india.html**: No issues found by these limited static checks
- **subscription-plans.html**: No issues found by these limited static checks
- **terms.html**: No issues found by these limited static checks

## Outstanding work before claiming WCAG 2.1 AA / GIGW / IS 17802 conformance
1. Run a full accessibility rules engine (e.g. axe-core) on the live rendered site at desktop/mobile sizes, including form errors, open menus, KYC and subscription confirmation paths; fix all actual findings.
2. Perform documented **human keyboard-only tests** on each page: tab order, focus visibility, menu opening/closing, Escape key behavior, skipped content, 200%/400% zoom, form error handling and interactive controls.
3. Perform **human screen-reader tests** (at least NVDA + Chrome on Windows and VoiceOver + Safari on mobile, with another applicable reader if relevant), checking landmarks, headings, forms, messages, PDF interaction, and mobile reading order.
4. Measure contrast for every content type and interaction state; verify text resize, reflow, pointer targets and low-vision usability in browsers.
5. Inspect production PHP, JavaScript, members/login flows, live KYC/upload and asynchronous confirmations; not available in the source bundle.
6. Supply **original Investor Charter and Disclosures PDFs**, along with any other investor-facing PDFs, to create and validate a logical tag tree, reading order, PDF language, title, tables, link annotations and alternative descriptions. Keep accessible HTML alternatives.
7. Obtain an independent qualified accessibility audit, remedy any findings and complete required BSE/RAASB reporting as applicable under the current SEBI circulars and timelines.
8. Check GIGW/IS 17802 requirements beyond WCAG web pages (governance, accessible documents, alternate services, complaints, multimedia and procured ICT).

## Installation
Back up public_html. Upload only the updated .html pages from this ZIP; review pages on a staging URL before overwriting live files. Copy sitemap.xml only if it is not older than the current live sitemap. Do **not** overwrite newer production pages or PHP. These changes did not alter server-side handlers. Test Contact, KYC, Plans and mobile navigation on live staging.

This is an **interim engineering remediation report**, not a claim that automated auditing, keyboard testing, screen-reader testing and PDF accessibility requirements are all satisfied.
