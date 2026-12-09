import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { useState } from 'react';

const imageUrl = (path) => path.startsWith('/images/')
    ? path
    : `/storage/${path.replace(/\\/g, '')}`;

export default function DomeGalleryIndex({ images }) {
    const [editing, setEditing] = useState(null);
    const form = useForm({
        image: null,
        alt_text: '',
        display_order: '',
        is_active: true,
    });

    const openEditor = (image) => {
        setEditing(image);
        form.setData({
            image: null,
            alt_text: image.alt_text || '',
            display_order: image.display_order,
            is_active: Boolean(image.is_active),
        });
    };

    const submit = (event) => {
        event.preventDefault();
        if (editing) {
            form.transform((data) => ({
                ...data,
                _method: 'put',
                display_order: data.display_order === '' ? 0 : Number(data.display_order),
            })).post(`/admin/dome-gallery/${editing.id}`, {
                preserveScroll: true,
                forceFormData: true,
                onSuccess: () => {
                    setEditing(null);
                    form.reset();
                },
            });
        } else {
            form.transform((data) => ({
                ...data,
                display_order: data.display_order === '' ? 0 : Number(data.display_order),
            })).post('/admin/dome-gallery', {
                preserveScroll: true,
                forceFormData: true,
                onSuccess: () => form.reset(),
            });
        }
    };

    const removeImage = (image) => {
        if (confirm(`Remove "${image.alt_text || 'this image'}" from the DomeGallery?`)) {
            router.delete(`/admin/dome-gallery/${image.id}`, { preserveScroll: true });
        }
    };

    return (
        <AdminLayout title="DomeGallery Management">
            <Head title="DomeGallery - Admin" />
            <div className="space-y-6">
                <div className="bg-white rounded-2xl shadow-md p-6">
                    <div className="mb-6">
                        <h1 className="text-2xl font-bold text-gray-900">DomeGallery Management</h1>
                        <p className="mt-1 text-gray-600">Add, replace, reorder, activate, or remove homepage gallery images.</p>
                    </div>

                    <form onSubmit={submit} className="grid grid-cols-1 gap-4 rounded-xl border border-gray-200 p-4 md:grid-cols-2" encType="multipart/form-data">
                        <div>
                            <label htmlFor="dome-image" className="mb-2 block text-sm font-medium text-gray-700">
                                {editing ? 'Replacement image' : 'Gallery image'}
                            </label>
                            <input
                                id="dome-image"
                                type="file"
                                accept="image/jpeg,image/png,image/gif,image/webp"
                                required={!editing}
                                onChange={(event) => form.setData('image', event.target.files[0] || null)}
                                className="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                            />
                            {form.errors.image && <p className="mt-1 text-sm text-red-600">{form.errors.image}</p>}
                        </div>
                        <div>
                            <label htmlFor="alt-text" className="mb-2 block text-sm font-medium text-gray-700">Alt text</label>
                            <input
                                id="alt-text"
                                type="text"
                                value={form.data.alt_text}
                                onChange={(event) => form.setData('alt_text', event.target.value)}
                                placeholder="Describe the image"
                                className="w-full rounded-lg border border-gray-300 px-3 py-2"
                            />
                            {form.errors.alt_text && <p className="mt-1 text-sm text-red-600">{form.errors.alt_text}</p>}
                        </div>
                        <div>
                            <label htmlFor="display-order" className="mb-2 block text-sm font-medium text-gray-700">Display order</label>
                            <input
                                id="display-order"
                                type="number"
                                min="0"
                                value={form.data.display_order}
                                onChange={(event) => form.setData('display_order', event.target.value)}
                                className="w-full rounded-lg border border-gray-300 px-3 py-2"
                            />
                        </div>
                        <label className="flex items-center gap-3 self-end pb-2 text-sm font-medium text-gray-700">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(event) => form.setData('is_active', event.target.checked)}
                                className="h-4 w-4 rounded border-gray-300"
                            />
                            Active on homepage
                        </label>
                        <div className="flex gap-3 md:col-span-2">
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="rounded-lg px-5 py-2.5 font-semibold text-white disabled:opacity-60"
                                style={{ backgroundColor: '#be1e2d' }}
                            >
                                {form.processing ? 'Saving...' : editing ? 'Update image' : 'Add image'}
                            </button>
                            {editing && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setEditing(null);
                                        form.reset();
                                    }}
                                    className="rounded-lg bg-gray-200 px-5 py-2.5 font-semibold text-gray-700"
                                >
                                    Cancel
                                </button>
                            )}
                        </div>
                    </form>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    {images.map((image) => (
                        <article key={image.id} className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-md">
                            <div className="aspect-[4/3] bg-gray-100">
                                <img src={imageUrl(image.image_path)} alt={image.alt_text || ''} className="h-full w-full object-cover" />
                            </div>
                            <div className="space-y-3 p-4">
                                <div className="flex items-center justify-between gap-3">
                                    <span className="text-sm font-semibold text-gray-900">Order {image.display_order}</span>
                                    <span className={`rounded-full px-2 py-1 text-xs font-semibold ${image.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700'}`}>
                                        {image.is_active ? 'Active' : 'Inactive'}
                                    </span>
                                </div>
                                <p className="truncate text-sm text-gray-500">{image.alt_text || 'No alt text'}</p>
                                <div className="flex gap-2">
                                    <button type="button" onClick={() => openEditor(image)} className="flex-1 rounded-lg bg-gray-100 px-3 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-200">
                                        Edit
                                    </button>
                                    <button type="button" onClick={() => removeImage(image)} className="flex-1 rounded-lg bg-red-50 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-100">
                                        Remove
                                    </button>
                                </div>
                            </div>
                        </article>
                    ))}
                </div>

                {images.length === 0 && (
                    <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-12 text-center">
                        <p className="font-semibold text-gray-700">No DomeGallery images</p>
                        <p className="mt-1 text-sm text-gray-500">Add an image using the form above.</p>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
