=== Ayzeo GEO + SEO ===
Contributors: ayzeo
Tags: ai-seo, ai-visibility, geo, generative-engine-optimization, seo-analytics
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track how ChatGPT, Claude, Perplexity, and Gemini mention your brand. The analytics layer for AI-era search, built for WordPress.

== Description ==

Ayzeo tracks how AI search engines — ChatGPT, Claude, Perplexity, Gemini — mention, cite, and recommend your brand. This plugin connects your WordPress site to the [Ayzeo platform](https://ayzeo.com), giving you visibility into how your content performs in the age of AI-powered search.

**AI Visibility Score Tracking**

Monitor your brand's visibility across the four major AI engines. Ayzeo queries each engine, analyzes the responses, and calculates a visibility score so you can see where you stand — and how that changes over time.

**Brand Mention & Citation Monitoring**

See exactly when and how AI engines mention your brand, link to your content, or recommend your products and services. Know which pages get cited and which ones don't.

**Sentiment Analysis**

Understand the tone of AI-generated mentions. Ayzeo classifies each mention as positive, neutral, or negative, helping you spot reputation issues before they spread.

**Competitor Share-of-Voice Benchmarking**

Compare your AI visibility against competitors. See who dominates the conversation in your niche and identify opportunities to close the gap.

**Content Optimization Recommendations**

Get actionable suggestions to improve how AI engines understand and reference your content. Recommendations are based on analysis of your site structure, content quality, and technical SEO factors.

**LLMs.txt & JSON-LD Schema Generation**

Generate and manage an `llms.txt` file that helps AI crawlers understand your site. The built-in editor lets you customize content or auto-generate it from your latest analysis. JSON-LD structured data support helps search engines and AI models parse your content accurately.

**White-Label Reports**

Agency accounts can generate white-label reports for client presentations, with your own branding and customized insights.

**Simple Setup**

Connect your WordPress site in minutes. Install the plugin, enter your Ayzeo API key, and start tracking. No complex configuration required.

= External Services =

This plugin connects to the Ayzeo platform API to provide its functionality. All analysis, AI visibility queries, and content generation are processed through the Ayzeo servers.

**Service:** Ayzeo API
**API Base URL:** [https://ayzeo.com/api](https://ayzeo.com/api)
**Website:** [https://ayzeo.com](https://ayzeo.com)
**Terms of Service:** [https://ayzeo.com/terms](https://ayzeo.com/terms)
**Privacy Policy:** [https://ayzeo.com/privacy](https://ayzeo.com/privacy)

Data sent to the Ayzeo API includes your site URL (for analysis), search queries (for AI visibility checks), and content prompts (for content generation). An API key is required and is transmitted as a Bearer token with each request. No personal user data is collected or shared beyond what is necessary for the plugin's functionality.

== Installation ==

1. Upload the `ayzeo-geo-seo` folder to the `/wp-content/plugins/` directory, or install directly through the WordPress plugin screen.
2. Activate the plugin through the "Plugins" screen in WordPress.
3. Go to **Ayzeo GEO+SEO → Settings** and enter your Ayzeo API key.
4. Click "Test Connection" to verify your API key works.
5. Navigate to the Dashboard to run your first analysis.

To get an API key, create an account at [ayzeo.com](https://ayzeo.com) and set up a project for your website.

== Frequently Asked Questions ==

= Do I need an Ayzeo account to use this plugin? =

Yes. The plugin requires an API key from [ayzeo.com](https://ayzeo.com). Create an account and add your website as a project to get your key.

= Which AI engines does Ayzeo track? =

Ayzeo tracks visibility across ChatGPT (OpenAI), Claude (Anthropic), Perplexity, and Gemini (Google).

= Does the plugin slow down my site? =

No. All analysis runs in the WordPress admin area and communicates with the Ayzeo API on demand. Nothing is added to your site's front-end that would affect page load times. The only front-end addition is the optional `llms.txt` endpoint.

= What is LLMs.txt? =

LLMs.txt is a proposed standard (similar to robots.txt) that helps AI models understand your website's content and structure. The plugin lets you generate, edit, and serve this file automatically at `yoursite.com/llms.txt`.

= Can I use this plugin on multiple sites? =

Yes, but each site needs its own project and API key in Ayzeo. Install the plugin on each site and configure it with the corresponding key.

== Screenshots ==

1. Dashboard — Overview of your AI visibility scores and recent analyses.
2. Analysis Results — Detailed breakdown of how AI engines reference your content.
3. AI Visibility Query — Test specific queries to see how AI engines respond about your brand.
4. Content Generation — Create AI-optimized content pages directly from WordPress.
5. LLMs.txt Editor — Manage your llms.txt file with live preview.
6. Settings — Simple API key configuration and connection testing.

== Changelog ==

= 1.1.1 =
* Fixed a "414 Request-URI Too Large" error when saving long content on the LLMs.txt page (for example, after using "Generate from Analysis"). The LLMs.txt content is now always submitted via POST instead of being placed in the URL, so saving works reliably regardless of content length or server configuration.

= 1.1.0 =
* Added LLMs.txt management with live preview editor and auto-generation from analysis.
* Improved database query caching for recent analyses, AI queries, and content pages.
* Enhanced data sanitization across all input fields.
* Added external services documentation for WordPress.org compliance.
* Tested up to WordPress 6.9.

= 1.0.0 =
* Initial release.
* AI visibility score tracking across ChatGPT, Claude, Perplexity, and Gemini.
* Brand mention and citation monitoring.
* Sentiment analysis for AI-generated mentions.
* Competitor share-of-voice benchmarking.
* Content optimization recommendations.
* Content page generation with WordPress post creation.
* Settings page with API key management and connection testing.

== Upgrade Notice ==

= 1.1.1 =
Fixes a "414 Request-URI Too Large" error when saving long LLMs.txt content. Recommended update for all users.

= 1.1.0 =
Adds LLMs.txt management, improved caching, and enhanced data sanitization. Recommended update for all users.

= 1.0.0 =
Initial release.
