=== Ayzeo GEO – AI Visibility, llms.txt, AI Crawlers and IndexNow ===
Contributors: ayzeo
Tags: geo, llms-txt, ai-crawlers, indexnow, ai-visibility
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Audit your site for AI search readiness and fix the issues. llms.txt, AI crawler rules and IndexNow, no account needed. AI visibility with a plan.

== Description ==

Ayzeo GEO is a WordPress plugin for generative engine optimization (GEO): it audits your site for AI search readiness, fixes the issues in one click, serves your llms.txt, writes AI crawler rules into robots.txt and submits new and updated pages through IndexNow. All of this runs on your own server, with no Ayzeo account and no AI service involved.

The Site Audit checks your 20 most important pages by default (you can choose 5 to 100) against 34 checks. The AI crawler rules cover 18 AI crawlers by name, grouped as search, assistant and training crawlers. IndexNow reaches Bing, Yandex, Seznam, Naver and Yep.

With a paid Ayzeo plan or trial, the plugin also tracks AI visibility: whether ChatGPT, Google AI Overviews, Gemini, Perplexity, Claude, Grok and Bing AI Mode mention and cite your brand. The GEO overview inside WordPress needs a Pro plan.

= Site Audit for AI search readiness =

Free and local. Ayzeo fetches your most important pages the way a crawler sees them and checks titles and meta descriptions, heading structure, canonical tags, structured data, Open Graph, author attribution, content freshness, image alt text, mixed content and render blocking. Site checks cover robots.txt, AI crawler access, sitemaps, llms.txt, the AI instructions page, HTTPS, security headers and redirects. Every check runs in PHP on your server. No page content is sent anywhere.

= One-click fixes =

Where a check fails, Ayzeo offers a fix: JSON-LD structured data built from your own WordPress content, meta description and Open Graph fallbacks when no SEO plugin provides them, and an alt text helper for images. Every fix is previewed first and can be reverted.

= llms.txt and llms-full.txt =

Generate your llms.txt from your published pages and posts, edit and preview it in WordPress and serve it at yoursite.com/llms.txt. Switch on automatic updates and it follows your site; a file you edited by hand is not overwritten. You can also publish llms-full.txt with the full text of the listed pages. With a paid Ayzeo plan or trial, Ayzeo can also draft llms.txt from a scan.

= AI instructions page =

Answer a short form, and the plugin builds a page with the facts AI assistants need about your company and saves it as a draft at /ai-instructions. You edit and publish it. This needs no account. The AI draft works with a free Ayzeo account: Ayzeo reads your home page and writes a first version, with a daily limit.

= AI crawler rules in robots.txt =

Allow or block each of 18 AI crawlers by name, for example GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot and Google-Extended. If your site has a physical robots.txt file, Ayzeo shows the block to paste instead.

= IndexNow for Bing and other search engines =

Bing is one of the indexes ChatGPT searches, and IndexNow tells Bing about new, updated and removed pages. Ayzeo submits through a background queue with retries and a log, serves the key file, and never submits noindex, draft, private, password protected or robots.txt blocked URLs. If Yoast, Rank Math, AIOSEO, SEOPress or Microsoft's IndexNow plugin already submits, Ayzeo stays off.

= AI visibility tracking (with a paid plan or trial) =

Connect a project on [ayzeo.com](https://ayzeo.com) to add:

* Deep scans with extra checks and suggested meta tags, JSON-LD and llms.txt content you can apply in one click
* AI visibility queries: ask a question and see how an AI engine answers it and which sources it used
* Content pages written for AI answers, saved in WordPress as a draft

= GEO overview in WordPress (Pro) =

Visibility share, mention rate, citation rate and average mention position, each with the change against the previous seven days, plus sentiment, a trend chart, your competitors ranked next to your brand and your top prompts.

== Installation ==

1. Install the plugin through Plugins, Add New, or upload its folder to `/wp-content/plugins/`.
2. Activate the plugin.
3. Open Ayzeo, Site Audit and run your first audit. No account is needed.
4. Open Ayzeo, Indexing and Crawlers to switch on IndexNow and review the AI crawler rules.
5. For the AI draft or AI visibility tracking, create a project at [ayzeo.com](https://ayzeo.com), generate an API token in Project settings, API tokens, and paste it under Ayzeo, Settings.

== Frequently Asked Questions ==

= Is there a WordPress plugin for llms.txt? =

Yes. Ayzeo GEO generates llms.txt from your published pages, lets you edit it and serves it at /llms.txt, without an account. It can also publish llms-full.txt.

= Can this plugin control AI crawlers in robots.txt? =

Yes. One setting writes explicit robots.txt rules for 18 AI crawlers, and you can allow or block each one. A physical robots.txt file gets a paste block instead.

= Does one plugin handle llms.txt, AI crawler rules and IndexNow together? =

Yes, all three, with no account. Google does not take part in IndexNow.

= Can it audit my site for AI search readiness and fix the issues? =

Yes. The Site Audit checks your most important pages and the site as a whole, and offers one-click fixes for structured data, meta descriptions, Open Graph tags and image alt text. A few content checks are rated by the Ayzeo platform and need a paid plan or trial.

= What does GEO mean here? =

Generative engine optimization: getting your site found, read and cited by AI assistants such as ChatGPT, Gemini and Google AI Overviews. Ayzeo GEO is not a geolocation plugin.

= Can it show whether ChatGPT and Google AI Overviews mention my brand? =

Yes, with a paid Ayzeo plan or trial. Tracked engines: ChatGPT, Google AI Overviews, Gemini, Perplexity, Claude, Grok and Bing AI Mode (DeepSeek on request). Which ones a project tracks depends on its plan.

= Do I need an Ayzeo account? =

Not for the Site Audit, the one-click fixes, IndexNow, the AI crawler rules, llms.txt or the AI instructions page builder. A free account adds the AI draft of the AI instructions page. A paid plan or trial adds deep scans, AI visibility queries and content pages, and a Pro plan adds the GEO overview.

= Does it conflict with Yoast, Rank Math, AIOSEO or SEOPress? =

No. Ayzeo detects them. If one of them already submits to IndexNow, Ayzeo stays off. Meta description and Open Graph fallbacks only output when no SEO plugin provides them, and applying a suggested title or description writes into your SEO plugin's own fields.

== External services ==

This plugin connects to two external services. Neither is contacted before you switch the corresponding feature on.

**Ayzeo (ayzeo.com)**

Used only after you save an API token. The plugin sends your token, your site address, the URL of the page you scan, the question you type into an AI visibility query or a content request and the AI model you pick for it, the number of pages a Site Audit asks for when it ranks your pages, the time window for the GEO overview, and the plugin version. "Draft with Ayzeo" (`POST /api/ai-instructions-draft`) sends the token, the plugin version and the site address, no page content; Ayzeo then reads your home page. The plugin receives your project details, analysis results and screenshots, suggested content, your top pages from Search Console, your tracked prompts, competitor logos, the current AI crawler list and your analytics. Service provided by Fyrma Inc. See the [terms](https://ayzeo.com/terms) and the [privacy policy](https://ayzeo.com/privacy).

**IndexNow (api.indexnow.org)**

Used only after you switch IndexNow on. The plugin sends the URLs you publish, update, unpublish or delete, your site host and the IndexNow key it generated for your site. It receives an HTTP status. The endpoint is operated by Microsoft and shares submissions with the participating search engines. See the [IndexNow documentation](https://www.indexnow.org/documentation) and Microsoft's [privacy statement](https://privacy.microsoft.com/privacystatement).

== Screenshots ==

1. Site Audit: AI search readiness score, the pages that were checked and the issues found on each.
2. Page report: every check with its evidence, the recommendation and a one-click fix.
3. AI crawler rules: allow or block 18 AI crawlers in robots.txt.
4. llms.txt editor with live preview.
5. IndexNow: submission settings, key check and the submission log.
6. GEO overview (Pro): your AI visibility figures with a trend chart and your competitors.
7. AI visibility query: ask an AI engine a question and see the answer and the sources it used.
8. Settings: connection, daily limits and diagnostics.

== Changelog ==

= 1.3.0 =
* New: "Generate from this site" builds llms.txt from your own pages and posts, without an account and without an AI service. You review the draft and save it.
* New: "Keep llms.txt up to date" rebuilds the file after you publish, change or remove content. A file you edited by hand is never overwritten.
* New: llms-full.txt, the full text of the listed pages in one file, built in the background from what a visitor sees.
* New: AI instructions page. A short form creates a page draft at /ai-instructions that you publish in WordPress.
* New: "Draft with Ayzeo" writes a first draft of that page. A free Ayzeo account is enough.
* Changed: a site connected with a free Ayzeo account shows which features need a plan.

Older versions: see changelog.txt in the plugin folder.

== Upgrade Notice ==

= 1.3.0 =
Generates llms.txt and llms-full.txt from your site and adds the AI instructions page, with no account needed for either.
