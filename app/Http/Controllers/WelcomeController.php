<?php

namespace App\Http\Controllers;

use App\Models\HeroBannerSetting;
use App\Models\HeroCarouselSlide;
use App\Models\HeroGalleryImage;
use App\Models\MainCategory;
use App\Models\Product;
use Inertia\Inertia;

class WelcomeController extends Controller
{
    /**
     * Display the welcome page.
     */
    public function index()
    {
        // Get all featured products with their main category
        $featuredProducts = Product::with('subcategory.mainCategory')
            ->where('is_featured', true)
            ->latest()
            ->get();

        // Separate featured products by gender (Men/Women categories)
        $forHer = $featuredProducts->filter(function ($product) {
            $categoryName = strtolower($product->subcategory->mainCategory->name ?? '');

            return str_contains($categoryName, 'women') ||
                   str_contains($categoryName, 'woman') ||
                   str_contains($categoryName, 'girl') ||
                   str_contains($categoryName, 'ladies') ||
                   str_contains($categoryName, 'female');
        })->take(5)->values();

        $forHim = $featuredProducts->filter(function ($product) {
            $categoryName = strtolower($product->subcategory->mainCategory->name ?? '');

            // Check for men/man/boy but NOT women (avoid matching 'men' in 'women')
            return (str_contains($categoryName, 'men') && ! str_contains($categoryName, 'women')) ||
                   (str_contains($categoryName, 'man') && ! str_contains($categoryName, 'woman')) ||
                   str_contains($categoryName, 'boy') ||
                   str_contains($categoryName, 'gents') ||
                   str_contains($categoryName, 'male');
        })->take(5)->values();

        $mainCategories = MainCategory::with('activeSubcategories')
            ->active()
            ->ordered()
            ->get();

        $galleryImages = HeroGalleryImage::query()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->pluck('image_path')
            ->map(fn ($path) => str_starts_with($path, '/images/')
                ? $path
                : '/storage/'.str_replace('\\', '', $path))
            ->values();

        if ($galleryImages->isEmpty()) {
            $galleryImages = collect(range(1, 30))->map(fn ($index) => "/images/hero/{$index}.png");
        }

        $carouselSlides = HeroCarouselSlide::query()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->map(fn ($slide) => [
                'id' => $slide->id,
                'desktopImage' => '/storage/'.str_replace('\\', '', $slide->desktop_image_path),
                'mobileImage' => '/storage/'.str_replace('\\', '', $slide->mobile_image_path),
                'redirectUrl' => $slide->redirect_url,
                'altText' => $slide->alt_text,
            ])
            ->values();

        return Inertia::render('Welcome', [
            'featuredForHer' => $forHer,
            'featuredForHim' => $forHim,
            'categories' => $mainCategories,
            'heroImages' => $galleryImages,
            'heroMode' => HeroBannerSetting::getValue('hero_mode', 'dome'),
            'carouselSlides' => $carouselSlides,
        ]);
    }
}
