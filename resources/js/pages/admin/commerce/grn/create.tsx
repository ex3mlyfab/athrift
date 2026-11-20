import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import React from 'react';
import {
    index,
    store,
} from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

export default function GRNCreate({ suppliers, stores, products }: any) {
    const { data, setData, post, processing, errors } = useForm({
        supplier_id: '',
        store_id: '',
        received_date: new Date().toISOString().split('T')[0],
        notes: '',
        items: [{ product_id: '', quantity: 1, unit_cost: 0, expiry_date: '' }],
    });

    const addItem = () => {
        setData('items', [
            ...data.items,
            { product_id: '', quantity: 1, unit_cost: 0, expiry_date: '' },
        ]);
    };

    const removeItem = (index: number) => {
        const newItems = [...data.items];
        newItems.splice(index, 1);
        setData('items', newItems);
    };

    const fieldError = (key: string): string | undefined =>
        (errors as Record<string, string | undefined>)[key];

    const updateItem = (index: number, field: string, value: any) => {
        const newItems = [...data.items] as any;
        newItems[index][field] = value;
        setData('items', newItems);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(store.url());
    };

    return (
        <>
            <Head title="Create GRN" />

            <div className="flex h-full flex-col">
                <header className="mb-8 flex items-center justify-between">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">
                            Create Goods Received Note
                        </h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Record new incoming inventory.
                        </p>
                    </div>
                    <Link
                        href={index.url()}
                        className="text-blue-600 hover:underline"
                    >
                        &larr; Back to GRNs
                    </Link>
                </header>

                <form
                    onSubmit={submit}
                    className="rounded-lg border border-gray-200 bg-white p-6 shadow-sm"
                >
                    <div className="mb-8 grid grid-cols-1 gap-6 md:grid-cols-3">
                        <div>
                            <Label htmlFor="supplier_id">Supplier</Label>
                            <select
                                id="supplier_id"
                                value={data.supplier_id}
                                onChange={(e) =>
                                    setData('supplier_id', e.target.value)
                                }
                                className="mt-1 flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                required
                            >
                                <option value="">Select Supplier...</option>
                                {suppliers.map((s: any) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                            {errors.supplier_id && (
                                <div className="mt-1 text-sm text-red-500">
                                    {errors.supplier_id}
                                </div>
                            )}
                        </div>

                        <div>
                            <Label htmlFor="store_id">Store (Location)</Label>
                            <select
                                id="store_id"
                                value={data.store_id}
                                onChange={(e) =>
                                    setData('store_id', e.target.value)
                                }
                                className="mt-1 flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                required
                            >
                                <option value="">Select Store...</option>
                                {stores.map((s: any) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                            {errors.store_id && (
                                <div className="mt-1 text-sm text-red-500">
                                    {errors.store_id}
                                </div>
                            )}
                        </div>

                        <div>
                            <Label htmlFor="received_date">Received Date</Label>
                            <Input
                                id="received_date"
                                type="date"
                                value={data.received_date}
                                onChange={(e) =>
                                    setData('received_date', e.target.value)
                                }
                                className="mt-1"
                                required
                            />
                            {errors.received_date && (
                                <div className="mt-1 text-sm text-red-500">
                                    {errors.received_date}
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="mb-6">
                        <Label htmlFor="notes">Notes (Optional)</Label>
                        <Input
                            id="notes"
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                            className="mt-1"
                            placeholder="Any delivery notes or references..."
                        />
                    </div>

                    <div className="mb-6 border-t pt-6">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="text-xl font-bold text-gray-800">
                                Received Items
                            </h2>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={addItem}
                            >
                                <Plus className="mr-2 h-4 w-4" /> Add Item
                            </Button>
                        </div>

                        {errors.items && (
                            <div className="mb-4 text-sm text-red-500">
                                {errors.items}
                            </div>
                        )}

                        <table className="w-full text-left">
                            <thead className="border-b bg-gray-50">
                                <tr>
                                    <th className="w-1/3 p-3 text-sm font-semibold text-gray-600">
                                        Product
                                    </th>
                                    <th className="p-3 text-sm font-semibold text-gray-600">
                                        Quantity
                                    </th>
                                    <th className="p-3 text-sm font-semibold text-gray-600">
                                        Unit Cost (₦)
                                    </th>
                                    <th className="p-3 text-sm font-semibold text-gray-600">
                                        Expiry Date (Opt)
                                    </th>
                                    <th className="w-16 p-3 text-sm font-semibold text-gray-600"></th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.items.map((item, index) => (
                                    <tr key={index} className="border-b">
                                        <td className="p-3">
                                            <select
                                                value={item.product_id}
                                                onChange={(e) =>
                                                    updateItem(
                                                        index,
                                                        'product_id',
                                                        e.target.value,
                                                    )
                                                }
                                                className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                                required
                                            >
                                                <option value="">
                                                    Select Product...
                                                </option>
                                                {products.map((p: any) => (
                                                    <option
                                                        key={p.id}
                                                        value={p.id}
                                                    >
                                                        {p.name}
                                                    </option>
                                                ))}
                                            </select>
                                            {fieldError(
                                                `items.${index}.product_id`,
                                            ) && (
                                                <div className="mt-1 text-xs text-red-500">
                                                    {fieldError(
                                                        `items.${index}.product_id`,
                                                    )}
                                                </div>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <Input
                                                type="number"
                                                min="1"
                                                value={item.quantity}
                                                onChange={(e) =>
                                                    updateItem(
                                                        index,
                                                        'quantity',
                                                        parseInt(
                                                            e.target.value,
                                                        ) || '',
                                                    )
                                                }
                                                required
                                            />
                                            {fieldError(
                                                `items.${index}.quantity`,
                                            ) && (
                                                <div className="mt-1 text-xs text-red-500">
                                                    {fieldError(
                                                        `items.${index}.quantity`,
                                                    )}
                                                </div>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={item.unit_cost}
                                                onChange={(e) =>
                                                    updateItem(
                                                        index,
                                                        'unit_cost',
                                                        parseFloat(
                                                            e.target.value,
                                                        ) || '',
                                                    )
                                                }
                                                required
                                            />
                                            {fieldError(
                                                `items.${index}.unit_cost`,
                                            ) && (
                                                <div className="mt-1 text-xs text-red-500">
                                                    {fieldError(
                                                        `items.${index}.unit_cost`,
                                                    )}
                                                </div>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <Input
                                                type="date"
                                                value={item.expiry_date}
                                                onChange={(e) =>
                                                    updateItem(
                                                        index,
                                                        'expiry_date',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </td>
                                        <td className="p-3 text-center">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    removeItem(index)
                                                }
                                                disabled={
                                                    data.items.length === 1
                                                }
                                                className="p-2 text-red-500 hover:text-red-700 disabled:cursor-not-allowed disabled:opacity-30"
                                            >
                                                <Trash2 className="h-5 w-5" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="flex justify-end pt-4">
                        <Button
                            type="submit"
                            disabled={processing}
                            className="bg-blue-600 px-8 py-2 font-bold text-white hover:bg-blue-700"
                        >
                            Save Goods Received Note
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

GRNCreate.layout = (page: any) => (
    <AdminLayout title="Create GRN">{page}</AdminLayout>
);
