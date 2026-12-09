<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
}
