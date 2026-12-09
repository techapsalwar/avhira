<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HeroBannerSetting;
use App\Models\HeroCarouselSlide;
use App\Models\HeroGalleryImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class AdminDomeGalleryController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin/DomeGallery/Index', [
            'images' => HeroGalleryImage::query()
                ->orderBy('display_order')
                ->orderBy('id')
                ->get(),
            'carouselSlides' => HeroCarouselSlide::query()
                ->orderBy('display_order')
                ->orderBy('id')
                ->get(),
            'heroMode' => HeroBannerSetting::getValue('hero_mode', 'dome'),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'alt_text' => 'nullable|string|max:255',
            'display_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $path = $request->file('image')->store('hero-gallery', 'public');
        HeroGalleryImage::create([
            'image_path' => $path,
            'alt_text' => $validated['alt_text'] ?? null,
            'display_order' => $validated['display_order'] ?? (HeroGalleryImage::max('display_order') + 1),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.dome-gallery.index')
            ->with('success', 'DomeGallery image added successfully.');
    }

    public function update(Request $request, HeroGalleryImage $heroGalleryImage)
    {
        $validated = $request->validate([
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'alt_text' => 'nullable|string|max:255',
            'display_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        if ($request->hasFile('image')) {
            $oldPath = $heroGalleryImage->image_path;
            $heroGalleryImage->image_path = $request->file('image')->store('hero-gallery', 'public');
            if (! str_starts_with($oldPath, '/images/')) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $heroGalleryImage->alt_text = $validated['alt_text'] ?? null;
        $heroGalleryImage->display_order = $validated['display_order'] ?? $heroGalleryImage->display_order;
        $heroGalleryImage->is_active = $request->boolean('is_active', $heroGalleryImage->is_active);
        $heroGalleryImage->save();

        return redirect()->route('admin.dome-gallery.index')
            ->with('success', 'DomeGallery image updated successfully.');
    }

    public function destroy(HeroGalleryImage $heroGalleryImage)
    {
        if (! str_starts_with($heroGalleryImage->image_path, '/images/')) {
            Storage::disk('public')->delete($heroGalleryImage->image_path);
        }
        $heroGalleryImage->delete();

        return redirect()->route('admin.dome-gallery.index')
            ->with('success', 'DomeGallery image removed successfully.');
    }

    public function updateHeroMode(Request $request)
    {
        $validated = $request->validate([
            'hero_mode' => 'required|in:dome,carousel',
        ]);

        HeroBannerSetting::setValue('hero_mode', $validated['hero_mode']);

        return redirect()->route('admin.dome-gallery.index')
            ->with('success', 'Homepage top banner mode updated.');
    }

    public function storeCarouselSlide(Request $request)
    {
        $validated = $request->validate([
            'desktop_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'mobile_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'redirect_url' => 'nullable|string|max:2048',
            'alt_text' => 'nullable|string|max:255',
            'display_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        HeroCarouselSlide::create([
            'desktop_image_path' => $request->file('desktop_image')->store('hero-carousel', 'public'),
            'mobile_image_path' => $request->file('mobile_image')->store('hero-carousel', 'public'),
            'redirect_url' => $validated['redirect_url'] ?: null,
            'alt_text' => $validated['alt_text'] ?: null,
            'display_order' => $validated['display_order'] ?? (HeroCarouselSlide::max('display_order') + 1),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.dome-gallery.index')
            ->with('success', 'Carousel banner pair added successfully.');
    }

    public function updateCarouselSlide(Request $request, HeroCarouselSlide $heroCarouselSlide)
    {
        $validated = $request->validate([
            'desktop_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'mobile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'redirect_url' => 'nullable|string|max:2048',
            'alt_text' => 'nullable|string|max:255',
            'display_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        if ($request->hasFile('desktop_image')) {
            Storage::disk('public')->delete($heroCarouselSlide->desktop_image_path);
            $heroCarouselSlide->desktop_image_path = $request->file('desktop_image')->store('hero-carousel', 'public');
        }

        if ($request->hasFile('mobile_image')) {
            Storage::disk('public')->delete($heroCarouselSlide->mobile_image_path);
            $heroCarouselSlide->mobile_image_path = $request->file('mobile_image')->store('hero-carousel', 'public');
        }

        $heroCarouselSlide->redirect_url = $validated['redirect_url'] ?: null;
        $heroCarouselSlide->alt_text = $validated['alt_text'] ?: null;
        $heroCarouselSlide->display_order = $validated['display_order'] ?? $heroCarouselSlide->display_order;
        $heroCarouselSlide->is_active = $request->boolean('is_active', $heroCarouselSlide->is_active);
        $heroCarouselSlide->save();

        return redirect()->route('admin.dome-gallery.index')
            ->with('success', 'Carousel banner pair updated successfully.');
    }

    public function destroyCarouselSlide(HeroCarouselSlide $heroCarouselSlide)
    {
        Storage::disk('public')->delete([
            $heroCarouselSlide->desktop_image_path,
            $heroCarouselSlide->mobile_image_path,
        ]);
        $heroCarouselSlide->delete();

        return redirect()->route('admin.dome-gallery.index')
            ->with('success', 'Carousel banner pair removed successfully.');
    }
}
