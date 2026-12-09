import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { useState } from 'react';

const storageUrl = (path) => path.startsWith('/images/')
    ? path
    : `/storage/${path.replace(/\\/g, '')}`;

export default function DomeGalleryIndex({ images, carouselSlides, heroMode = 'dome' }) {
    const [activeTab, setActiveTab] = useState(heroMode === 'carousel' ? 'carousel' : 'dome');
    const [editingDome, setEditingDome] = useState(null);
    const [editingCarousel, setEditingCarousel] = useState(null);

    const domeForm = useForm({
        image: null,
        alt_text: '',
        display_order: '',
        is_active: true,
    });

    const carouselForm = useForm({
        desktop_image: null,
        mobile_image: null,
        redirect_url: '',
        alt_text: '',
        display_order: '',
        is_active: true,
    });

    const [notice, setNotice] = useState(null);
    const [formKey, setFormKey] = useState(0);

    const setMode = (mode) => {
        if (mode === heroMode) {
            return;
        }

        router.post('/admin/dome-gallery/hero-mode', { hero_mode: mode }, {
            preserveScroll: true,
            onSuccess: () => setNotice({ type: 'success', text: `Top banner switched to ${mode === 'carousel' ? 'Carousel Banner' : 'DomeGallery'}.` }),
            onError: () => setNotice({ type: 'error', text: 'Could not switch the top banner mode.' }),
        });
    };

    const submitDomeImage = (event) => {
        event.preventDefault();
        const transform = (data) => ({
            ...data,
            is_active: data.is_active ? 1 : 0,
            display_order: data.display_order === '' ? 0 : Number(data.display_order),
            ...(editingDome ? { _method: 'put' } : {}),
        });

        const url = editingDome ? `/admin/dome-gallery/${editingDome.id}` : '/admin/dome-gallery';
        const wasEditing = Boolean(editingDome);

        setNotice(null);
        domeForm.transform(transform);
        domeForm.post(url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                setEditingDome(null);
                domeForm.reset();
                setFormKey((key) => key + 1);
                setNotice({ type: 'success', text: wasEditing ? 'Gallery image updated.' : 'Gallery image added.' });
            },
            onError: () => setNotice({ type: 'error', text: 'The image could not be saved. Check the highlighted fields.' }),
        });
    };

    const editDome = (image) => {
        setEditingDome(image);
        domeForm.setData({
            image: null,
            alt_text: image.alt_text || '',
            display_order: image.display_order,
            is_active: Boolean(image.is_active),
        });
    };

    const removeDome = (image) => {
        if (confirm(`Remove "${image.alt_text || 'this image'}" from the DomeGallery?`)) {
            router.delete(`/admin/dome-gallery/${image.id}`, { preserveScroll: true });
        }
    };

    const submitCarousel = (event) => {
        event.preventDefault();
        const transform = (data) => {
            const payload = {
                ...data,
                is_active: data.is_active ? 1 : 0,
                ...(editingCarousel ? { _method: 'put' } : {}),
            };

            if (data.display_order === '') {
                delete payload.display_order;
            }

            return payload;
        };
        const finish = () => {
            setEditingCarousel(null);
            carouselForm.reset();
            setFormKey((key) => key + 1);
            setNotice({ type: 'success', text: editingCarousel ? 'Banner pair updated.' : 'Banner pair added.' });
        };
        const options = {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: finish,
            onError: () => setNotice({ type: 'error', text: 'The banner pair could not be saved. Check the highlighted fields.' }),
        };

        setNotice(null);
        const url = editingCarousel
            ? `/admin/dome-gallery/carousel-slides/${editingCarousel.id}`
            : '/admin/dome-gallery/carousel-slides';
        carouselForm.transform(transform);
        carouselForm.post(url, options);
    };

    const editCarousel = (slide) => {
        setEditingCarousel(slide);
        carouselForm.setData({
            desktop_image: null,
            mobile_image: null,
            redirect_url: slide.redirect_url || '',
            alt_text: slide.alt_text || '',
            display_order: slide.display_order,
            is_active: Boolean(slide.is_active),
        });
    };

    const removeCarousel = (slide) => {
        if (confirm('Remove this carousel banner pair?')) {
            router.delete(`/admin/dome-gallery/carousel-slides/${slide.id}`, { preserveScroll: true });
        }
    };

    return (
        <AdminLayout title="Top Banner">
            <Head title="Top Banner - Admin" />
            <div className="space-y-6">
                <div className="rounded-2xl bg-white p-6 shadow-md">
                    <div className="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h1 className="text-2xl font-bold text-gray-900">Top Banner</h1>
                            <p className="mt-1 text-gray-600">Choose and manage the full homepage hero background.</p>
                        </div>
                        <div className="inline-flex w-fit rounded-xl bg-gray-100 p-1" role="group" aria-label="Top banner mode">
                            <button
                                type="button"
                                onClick={() => setMode('dome')}
                                className={`rounded-lg px-4 py-2 text-sm font-semibold transition ${heroMode === 'dome' ? 'bg-white text-gray-900 shadow' : 'text-gray-600'}`}
                            >
                                DomeGallery
                            </button>
                            <button
                                type="button"
                                onClick={() => setMode('carousel')}
                                className={`rounded-lg px-4 py-2 text-sm font-semibold transition ${heroMode === 'carousel' ? 'text-white shadow' : 'text-gray-600'}`}
                                style={heroMode === 'carousel' ? { backgroundColor: '#be1e2d' } : {}}
                            >
                                Carousel Banner
                            </button>
                        </div>
                    </div>
                </div>

                {notice && (
                    <div role="status" className={`rounded-xl px-4 py-3 text-sm font-medium ${notice.type === 'success' ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800'}`}>
                        {notice.text}
                    </div>
                )}

                <div className="rounded-2xl bg-white p-2 shadow-md">
                    <nav className="flex gap-2" aria-label="Top banner sections">
                        <button type="button" onClick={() => setActiveTab('dome')} className={`rounded-lg px-4 py-2 text-sm font-semibold ${activeTab === 'dome' ? 'bg-avhira-bg text-avhira-red' : 'text-gray-600 hover:bg-gray-50'}`}>
                            DomeGallery Images
                        </button>
                        <button type="button" onClick={() => setActiveTab('carousel')} className={`rounded-lg px-4 py-2 text-sm font-semibold ${activeTab === 'carousel' ? 'bg-avhira-bg text-avhira-red' : 'text-gray-600 hover:bg-gray-50'}`}>
                            Carousel Pairs
                        </button>
                    </nav>
                </div>

                {activeTab === 'dome' && (
                    <div className="space-y-6">
                        <form key={formKey} onSubmit={submitDomeImage} className="grid grid-cols-1 gap-4 rounded-2xl bg-white p-6 shadow-md md:grid-cols-2">
                            <div>
                                <label htmlFor="dome-image" className="mb-2 block text-sm font-medium text-gray-700">{editingDome ? 'Replacement image' : 'Gallery image'}</label>
                                <input id="dome-image" type="file" accept="image/jpeg,image/png,image/gif,image/webp" required={!editingDome} onChange={(event) => domeForm.setData('image', event.target.files[0] || null)} className="w-full rounded-lg border border-gray-300 px-3 py-2" />
                            </div>
                            <div>
                                <label htmlFor="dome-alt" className="mb-2 block text-sm font-medium text-gray-700">Alt text</label>
                                <input id="dome-alt" type="text" value={domeForm.data.alt_text} onChange={(event) => domeForm.setData('alt_text', event.target.value)} className="w-full rounded-lg border border-gray-300 px-3 py-2" />
                            </div>
                            <div>
                                <label htmlFor="dome-order" className="mb-2 block text-sm font-medium text-gray-700">Display order</label>
                                <input id="dome-order" type="number" min="0" value={domeForm.data.display_order} onChange={(event) => domeForm.setData('display_order', event.target.value)} className="w-full rounded-lg border border-gray-300 px-3 py-2" />
                            </div>
                            <label className="flex items-center gap-3 self-end pb-2 text-sm font-medium text-gray-700">
                                <input type="checkbox" checked={domeForm.data.is_active} onChange={(event) => domeForm.setData('is_active', event.target.checked)} className="h-4 w-4" />
                                Active
                            </label>
                            <div className="flex gap-3 md:col-span-2">
                                <button type="submit" disabled={domeForm.processing} className="rounded-lg px-5 py-2.5 font-semibold text-white" style={{ backgroundColor: '#be1e2d' }}>
                                    {editingDome ? 'Update image' : 'Add image'}
                                </button>
                                {editingDome && <button type="button" onClick={() => { setEditingDome(null); domeForm.reset(); }} className="rounded-lg bg-gray-200 px-5 py-2.5 font-semibold">Cancel</button>}
                            </div>
                        </form>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            {images.map((image) => (
                                <article key={image.id} className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-md">
                                    <div className="aspect-[4/3] bg-gray-100"><img src={storageUrl(image.image_path)} alt={image.alt_text || ''} className="h-full w-full object-cover" /></div>
                                    <div className="space-y-3 p-4">
                                        <div className="flex justify-between"><span className="text-sm font-semibold">Order {image.display_order}</span><span className="text-xs">{image.is_active ? 'Active' : 'Inactive'}</span></div>
                                        <div className="flex gap-2">
                                            <button type="button" onClick={() => editDome(image)} className="flex-1 rounded-lg bg-gray-100 px-3 py-2 text-sm font-semibold">Edit</button>
                                            <button type="button" onClick={() => removeDome(image)} className="flex-1 rounded-lg bg-red-50 px-3 py-2 text-sm font-semibold text-red-700">Remove</button>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    </div>
                )}

                {activeTab === 'carousel' && (
                    <div className="space-y-6">
                        <form key={formKey} onSubmit={submitCarousel} className="grid grid-cols-1 gap-4 rounded-2xl bg-white p-6 shadow-md md:grid-cols-2">
                            <div>
                                <label htmlFor="desktop-banner" className="mb-2 block text-sm font-medium text-gray-700">{editingCarousel ? 'Replacement desktop image' : 'Desktop image'}</label>
                                <input id="desktop-banner" type="file" accept="image/jpeg,image/png,image/gif,image/webp" required={!editingCarousel} onChange={(event) => carouselForm.setData('desktop_image', event.target.files[0] || null)} className="w-full rounded-lg border border-gray-300 px-3 py-2" />
                                {carouselForm.errors.desktop_image && <p className="mt-1 text-sm text-red-600">{carouselForm.errors.desktop_image}</p>}
                            </div>
                            <div>
                                <label htmlFor="mobile-banner" className="mb-2 block text-sm font-medium text-gray-700">{editingCarousel ? 'Replacement mobile image' : 'Mobile image'}</label>
                                <input id="mobile-banner" type="file" accept="image/jpeg,image/png,image/gif,image/webp" required={!editingCarousel} onChange={(event) => carouselForm.setData('mobile_image', event.target.files[0] || null)} className="w-full rounded-lg border border-gray-300 px-3 py-2" />
                                {carouselForm.errors.mobile_image && <p className="mt-1 text-sm text-red-600">{carouselForm.errors.mobile_image}</p>}
                            </div>
                            <div>
                                <label htmlFor="redirect-url" className="mb-2 block text-sm font-medium text-gray-700">Redirect link</label>
                                <input id="redirect-url" type="text" value={carouselForm.data.redirect_url} onChange={(event) => carouselForm.setData('redirect_url', event.target.value)} placeholder="/products or https://example.com" className="w-full rounded-lg border border-gray-300 px-3 py-2" />
                            </div>
                            <div>
                                <label htmlFor="carousel-alt" className="mb-2 block text-sm font-medium text-gray-700">Alt text</label>
                                <input id="carousel-alt" type="text" value={carouselForm.data.alt_text} onChange={(event) => carouselForm.setData('alt_text', event.target.value)} className="w-full rounded-lg border border-gray-300 px-3 py-2" />
                            </div>
                            <div>
                                <label htmlFor="carousel-order" className="mb-2 block text-sm font-medium text-gray-700">Display order</label>
                                <input id="carousel-order" type="number" min="0" value={carouselForm.data.display_order} onChange={(event) => carouselForm.setData('display_order', event.target.value)} className="w-full rounded-lg border border-gray-300 px-3 py-2" />
                            </div>
                            <label className="flex items-center gap-3 self-end pb-2 text-sm font-medium text-gray-700">
                                <input type="checkbox" checked={carouselForm.data.is_active} onChange={(event) => carouselForm.setData('is_active', event.target.checked)} className="h-4 w-4" />
                                Active
                            </label>
                            <div className="flex gap-3 md:col-span-2">
                                <button type="submit" disabled={carouselForm.processing} className="rounded-lg px-5 py-2.5 font-semibold text-white" style={{ backgroundColor: '#be1e2d' }}>
                                    {editingCarousel ? 'Update banner pair' : 'Add banner pair'}
                                </button>
                                {editingCarousel && <button type="button" onClick={() => { setEditingCarousel(null); carouselForm.reset(); }} className="rounded-lg bg-gray-200 px-5 py-2.5 font-semibold">Cancel</button>}
                            </div>
                        </form>

                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            {carouselSlides.map((slide) => (
                                <article key={slide.id} className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-md">
                                    <div className="grid grid-cols-2 gap-1 bg-gray-100">
                                        <div><p className="px-2 py-1 text-xs font-semibold text-gray-500">Desktop</p><img src={storageUrl(slide.desktop_image_path)} alt="" className="aspect-video w-full object-cover" /></div>
                                        <div><p className="px-2 py-1 text-xs font-semibold text-gray-500">Mobile</p><img src={storageUrl(slide.mobile_image_path)} alt="" className="aspect-[4/3] w-full object-cover" /></div>
                                    </div>
                                    <div className="space-y-3 p-4">
                                        <div className="flex justify-between gap-3"><span className="text-sm font-semibold">Order {slide.display_order}</span><span className="text-xs">{slide.is_active ? 'Active' : 'Inactive'}</span></div>
                                        <p className="truncate text-sm text-gray-500">{slide.redirect_url || 'No redirect link'}</p>
                                        <div className="flex gap-2">
                                            <button type="button" onClick={() => editCarousel(slide)} className="flex-1 rounded-lg bg-gray-100 px-3 py-2 text-sm font-semibold">Edit</button>
                                            <button type="button" onClick={() => removeCarousel(slide)} className="flex-1 rounded-lg bg-red-50 px-3 py-2 text-sm font-semibold text-red-700">Remove</button>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>

                        {carouselSlides.length === 0 && (
                            <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-12 text-center">
                                <p className="font-semibold text-gray-700">No carousel banner pairs</p>
                            </div>
                        )}
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
