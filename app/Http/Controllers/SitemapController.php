<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\LegalDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $categories = Category::query()
            ->active()
            ->ordered()
            ->orderBy('id')
            ->get(['id', 'slug', 'updated_at']);

        $products = Product::query()
            ->active()
            ->whereHas('category', fn (Builder $q): Builder => $q->active())
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get(['slug', 'updated_at']);

        $urls = [
            [
                'loc' => route('home'),
                'changefreq' => 'daily',
                'priority' => '1.0',
                'lastmod' => $products->first()?->updated_at?->toAtomString(),
            ],
            [
                'loc' => route('products.index'),
                'changefreq' => 'daily',
                'priority' => '0.9',
                'lastmod' => $products->first()?->updated_at?->toAtomString(),
            ],
            [
                'loc' => route('help.index'),
                'changefreq' => 'monthly',
                'priority' => '0.7',
                'lastmod' => null,
            ],
        ];

        if (LegalDocuments::published()) {
            foreach (array_keys(LegalDocuments::PAGES) as $document) {
                $urls[] = [
                    'loc' => route('legal.'.$document),
                    'changefreq' => 'monthly',
                    'priority' => '0.5',
                    'lastmod' => LegalDocuments::UPDATED,
                ];
            }
        }

        foreach ($categories as $category) {
            $urls[] = [
                'loc' => route('products.index', ['categoria' => $category->slug]),
                'changefreq' => 'weekly',
                'priority' => '0.8',
                'lastmod' => $category->updated_at?->toAtomString(),
            ];
        }

        foreach ($products as $product) {
            $urls[] = [
                'loc' => route('products.show', $product->slug),
                'changefreq' => 'weekly',
                'priority' => '0.8',
                'lastmod' => $product->updated_at?->toAtomString(),
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $entry) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>'.htmlspecialchars($entry['loc'], ENT_XML1, 'UTF-8')."</loc>\n";
            if (! empty($entry['lastmod'])) {
                $xml .= '    <lastmod>'.htmlspecialchars($entry['lastmod'], ENT_XML1, 'UTF-8')."</lastmod>\n";
            }
            $xml .= '    <changefreq>'.$entry['changefreq']."</changefreq>\n";
            $xml .= '    <priority>'.$entry['priority']."</priority>\n";
            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
