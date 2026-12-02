<?php
/**
 * SolveAll360 FMS — Reusable HTML SEO & Keyword Boilerplate
 * Drop into any public or authenticated page <head> to configure title, description,
 * SEO keywords, canonical URL, hreflang, Open Graph, Twitter Cards, and Schema.org JSON-LD.
 */

if (!function_exists('fms_seo_head')) {
    function fms_seo_head(array $opts): void {
        $e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

        $url         = $opts['url'] ?? (APP_URL . '/');
        $title       = $opts['title'] ?? 'Flow Management System (FMS) — Visual Workflow & Sub-Flow Automation | SolveAll360';
        $description = $opts['description'] ?? 'Visual drag-and-drop Flow Management System (FMS) with modular sub-flows, team photo assignments, conditional routing, and real-time input-to-output tracking.';
        $keywords    = $opts['keywords'] ?? 'flow management system, FMS software, workflow automation canvas, sub-flow orchestration, purchase order workflow, task tracking dashboard, business process management, SolveAll360 FMS';
        $robots      = $opts['robots'] ?? 'index, follow, max-image-preview:large';
        $image       = $opts['image'] ?? (APP_URL . '/assets/og-fms.png');
        $imageAlt    = $opts['image_alt'] ?? $title;
        $locale      = $opts['locale'] ?? 'en_IN';
        $hreflang    = $opts['hreflang'] ?? 'en-IN';
        $themeColor  = $opts['theme_color'] ?? '#F5F5F7';
        $isPublic    = strpos($robots, 'noindex') === false;

        echo "\n  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0, viewport-fit=cover\">\n";
        echo "  <title>" . $e($title) . "</title>\n";
        echo "  <meta name=\"description\" content=\"" . $e($description) . "\">\n";
        if ($keywords !== '') {
            echo "  <meta name=\"keywords\" content=\"" . $e($keywords) . "\">\n";
        }
        echo "  <meta name=\"author\" content=\"SolveAll360\">\n";
        echo "  <meta name=\"robots\" content=\"" . $e($robots) . "\">\n";
        echo "  <meta name=\"theme-color\" content=\"" . $e($themeColor) . "\">\n";
        // Favicons (browser tab, Google results, iOS/Android home screen). ?v= busts old cached "no icon" results.
        $iv = '?v=20261202';
        echo "  <link rel=\"icon\" type=\"image/svg+xml\" href=\"" . $e(APP_URL . '/favicon.svg' . $iv) . "\">\n";
        echo "  <link rel=\"icon\" type=\"image/png\" sizes=\"48x48\" href=\"" . $e(APP_URL . '/favicon-48.png' . $iv) . "\">\n";
        echo "  <link rel=\"icon\" href=\"" . $e(APP_URL . '/favicon.ico' . $iv) . "\" sizes=\"any\">\n";
        echo "  <link rel=\"apple-touch-icon\" href=\"" . $e(APP_URL . '/apple-touch-icon.png' . $iv) . "\">\n";
        echo "  <link rel=\"manifest\" href=\"" . $e(APP_URL . '/site.webmanifest') . "\">\n";
        echo "  <link rel=\"canonical\" href=\"" . $e($url) . "\">\n";

        if ($isPublic) {
            echo "  <link rel=\"alternate\" hreflang=\"" . $e($hreflang) . "\" href=\"" . $e($url) . "\">\n";
            echo "  <link rel=\"alternate\" hreflang=\"x-default\" href=\"" . $e($url) . "\">\n";
        }

        // Open Graph & Twitter Cards
        echo "  <meta property=\"og:type\" content=\"website\">\n";
        echo "  <meta property=\"og:site_name\" content=\"SolveAll360 FMS\">\n";
        echo "  <meta property=\"og:locale\" content=\"" . $e($locale) . "\">\n";
        echo "  <meta property=\"og:url\" content=\"" . $e($url) . "\">\n";
        echo "  <meta property=\"og:title\" content=\"" . $e($title) . "\">\n";
        echo "  <meta property=\"og:description\" content=\"" . $e($description) . "\">\n";
        echo "  <meta property=\"og:image\" content=\"" . $e($image) . "\">\n";
        echo "  <meta property=\"og:image:width\" content=\"1200\">\n";
        echo "  <meta property=\"og:image:height\" content=\"630\">\n";
        echo "  <meta property=\"og:image:alt\" content=\"" . $e($imageAlt) . "\">\n";
        echo "  <meta name=\"twitter:card\" content=\"summary_large_image\">\n";
        echo "  <meta name=\"twitter:url\" content=\"" . $e($url) . "\">\n";
        echo "  <meta name=\"twitter:title\" content=\"" . $e($title) . "\">\n";
        echo "  <meta name=\"twitter:description\" content=\"" . $e($description) . "\">\n";
        echo "  <meta name=\"twitter:image\" content=\"" . $e($image) . "\">\n";
        echo "  <meta name=\"twitter:image:alt\" content=\"" . $e($imageAlt) . "\">\n";

        // Schema.org JSON-LD on public indexable pages
        if ($isPublic) {
            $graph = [
                [
                    '@type' => 'Organization',
                    '@id'   => 'https://solveall360.com/#organization',
                    'name'  => 'SolveAll360',
                    'url'   => 'https://solveall360.com/',
                ],
                [
                    '@type' => 'WebSite',
                    '@id'   => APP_URL . '/#website',
                    'name'  => 'SolveAll360 FMS',
                    'url'   => APP_URL . '/',
                    'inLanguage' => $hreflang,
                    'publisher'  => ['@id' => 'https://solveall360.com/#organization'],
                ],
                [
                    '@type' => 'WebPage',
                    '@id'   => $url . '#webpage',
                    'url'   => $url,
                    'name'  => $title,
                    'description' => $description,
                    'inLanguage'  => $hreflang,
                    'isPartOf'    => ['@id' => APP_URL . '/#website'],
                ],
                [
                    '@type' => 'SoftwareApplication',
                    '@id'   => $url . '#software',
                    'name'  => 'SolveAll360 Flow Management System',
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'description' => $description,
                    'keywords' => $keywords,
                    'url' => $url,
                    'featureList' => [
                        'Visual SVG node workflow builder',
                        'Modular Sub-Flows linked by Unique Flow ID',
                        'Candidate and Team photo assignments per step',
                        'Decision branching (Packaging vs Rejection / Purchase Return)',
                        'Consistent user-wise task dashboard',
                        'End-to-end Input to Output execution tracking',
                    ],
                ],
            ];
            if (!empty($opts['faq']) && is_array($opts['faq'])) {
                $graph[] = [
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(static fn($qa) => [
                        '@type' => 'Question',
                        'name'  => $qa[0],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]],
                    ], $opts['faq']),
                ];
            }
            $json = str_replace('</', '<\/', json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            echo "  <script type=\"application/ld+json\">\n" . $json . "\n  </script>\n";
        }
    }
}
