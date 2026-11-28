import { Head, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus, Edit2 } from 'lucide-react';
import React, { useMemo, useState } from 'react';
import {
    storeProduct,
    updateProduct,
} from '@/actions/App/Http/Controllers/Admin/Commerce/CatalogController';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

interface Product {
    id: string;
    sku: string | null;
    name: string;
    type: string;
    price: string;
    is_active: boolean;
    is_inventory_tracked: boolean;
    category_id?: string | null;
    unit_of_measure_id?: string | null;
    category?: { name: string };
    unit_of_measure?: { abbreviation: string };
}

interface Props {
    products: Product[];
    categories: any[];
    units: any[];
}

export default function Products({ products, categories, units }: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [editProduct, setEditProduct] = useState<Product | null>(null);

    const {
        data: createData,
        setData: setCreateData,
        post: postCreate,
        processing: createProcessing,
        errors: createErrors,
        reset: resetCreate,
    } = useForm({
        name: '',
        type: 'physical',
        price: '',
        category_id: '',
        unit_of_measure_id: '',
        is_inventory_tracked: true,
    });

    const {
        data: editData,
        setData: setEditData,
        patch: patchEdit,
        processing: editProcessing,
        errors: editErrors,
    } = useForm({
        name: '',
        type: 'physical',
        price: '',
        category_id: '',
        unit_of_measure_id: '',
        is_inventory_tracked: true,
        is_active: true,
    });

    const submitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        postCreate(storeProduct.url(), {
            onSuccess: () => {
                setCreateOpen(false);
                resetCreate();
            },
        });
    };

    const submitEdit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!editProduct) {
            return;
        }

        patchEdit(updateProduct.url(editProduct.id), {
            onSuccess: () => {
                setEditProduct(null);
            },
        });
    };

    const openEditDialog = (product: Product) => {
        setEditProduct(product);
        setEditData({
            name: product.name,
            type: product.type,
            price: product.price,
            category_id: product.category_id || '',
            unit_of_measure_id: product.unit_of_measure_id || '',
            is_inventory_tracked: product.is_inventory_tracked,
            is_active: product.is_active,
        });
    };

    const columns = useMemo<ColumnDef<Product>[]>(
        () => [
            {
                accessorKey: 'sku',
                header: 'SKU',
                cell: ({ row }) => (
                    <span className="font-mono text-xs">
                        {row.original.sku || 'N/A'}
                    </span>
                ),
            },
            {
                accessorKey: 'name',
                header: 'Product Name',
                cell: ({ row }) => (
                    <div>
                        <div className="font-medium">{row.original.name}</div>
                        <div className="text-xs text-gray-500">
                            {row.original.category?.name || 'Uncategorized'}
                        </div>
                    </div>
                ),
            },
            {
                accessorKey: 'type',
                header: 'Type',
                cell: ({ row }) => (
                    <span className="capitalize">{row.original.type}</span>
                ),
            },
            {
                accessorKey: 'price',
                header: 'Base Price',
                cell: ({ row }) => {
                    const price = parseFloat(row.original.price);

                    return new Intl.NumberFormat('en-NG', {
                        style: 'currency',
                        currency: 'NGN',
                    }).format(price);
                },
            },
            {
                id: 'uom',
                header: 'UoM',
                cell: ({ row }) =>
                    row.original.unit_of_measure?.abbreviation || '-',
            },
            {
                accessorKey: 'is_active',
                header: 'Status',
                cell: ({ row }) => (
                    <span
                        className={`rounded-full px-2 py-1 text-xs ${row.original.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}
                    >
                        {row.original.is_active ? 'Active' : 'Inactive'}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: '',
                cell: ({ row }) => (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="ghost" className="h-8 w-8 p-0">
                                <span className="sr-only">Open menu</span>
                                <Edit2 className="h-4 w-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                onClick={() => openEditDialog(row.original)}
                            >
                                Edit Product
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Products" />
            <div className="flex h-full flex-col gap-6">
                <header className="flex items-center justify-between">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">
                            Products
                        </h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Manage your cooperative's inventory items and
                            services.
                        </p>
                    </div>

                    <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                        <DialogTrigger asChild>
                            <Button className="bg-emerald-600 hover:bg-emerald-700">
                                <Plus className="mr-2 h-4 w-4" /> Add Product
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="sm:max-w-[425px]">
                            <DialogHeader>
                                <DialogTitle>Add New Product</DialogTitle>
                                <DialogDescription>
                                    Add a new product or service to your
                                    catalog.
                                </DialogDescription>
                            </DialogHeader>
                            <form
                                onSubmit={submitCreate}
                                className="grid gap-4 py-4"
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input
                                        id="name"
                                        value={createData.name}
                                        onChange={(e) =>
                                            setCreateData(
                                                'name',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="e.g. Rice 50kg"
                                    />
                                    {createErrors.name && (
                                        <span className="text-sm text-red-500">
                                            {createErrors.name}
                                        </span>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="price">Price (₦)</Label>
                                    <Input
                                        id="price"
                                        type="number"
                                        step="0.01"
                                        value={createData.price}
                                        onChange={(e) =>
                                            setCreateData(
                                                'price',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="0.00"
                                    />
                                    {createErrors.price && (
                                        <span className="text-sm text-red-500">
                                            {createErrors.price}
                                        </span>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="type">Type</Label>
                                    <select
                                        id="type"
                                        value={createData.type}
                                        onChange={(e) =>
                                            setCreateData(
                                                'type',
                                                e.target.value,
                                            )
                                        }
                                        className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                    >
                                        <option value="physical">
                                            Physical Item
                                        </option>
                                        <option value="service">Service</option>
                                    </select>
                                    {createErrors.type && (
                                        <span className="text-sm text-red-500">
                                            {createErrors.type}
                                        </span>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="category_id">
                                        Category (Optional)
                                    </Label>
                                    <select
                                        id="category_id"
                                        value={createData.category_id}
                                        onChange={(e) =>
                                            setCreateData(
                                                'category_id',
                                                e.target.value,
                                            )
                                        }
                                        className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                    >
                                        <option value="">None</option>
                                        {categories.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="unit_of_measure_id">
                                        Unit of Measure (Optional)
                                    </Label>
                                    <select
                                        id="unit_of_measure_id"
                                        value={createData.unit_of_measure_id}
                                        onChange={(e) =>
                                            setCreateData(
                                                'unit_of_measure_id',
                                                e.target.value,
                                            )
                                        }
                                        className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                    >
                                        <option value="">None</option>
                                        {units.map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.name} ({u.abbreviation})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="mt-2 flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        id="is_inventory_tracked"
                                        checked={
                                            createData.is_inventory_tracked
                                        }
                                        onChange={(e) =>
                                            setCreateData(
                                                'is_inventory_tracked',
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    <Label htmlFor="is_inventory_tracked">
                                        Track Inventory
                                    </Label>
                                </div>
                                <div className="mt-4 flex justify-end">
                                    <Button
                                        type="submit"
                                        disabled={createProcessing}
                                    >
                                        Save Product
                                    </Button>
                                </div>
                            </form>
                        </DialogContent>
                    </Dialog>
                </header>

                <div className="flex-1 rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                    <DataTable columns={columns} data={products} />
                </div>
            </div>

            {/* Edit Product Dialog */}
            <Dialog
                open={!!editProduct}
                onOpenChange={(open) => !open && setEditProduct(null)}
            >
                <DialogContent className="sm:max-w-[500px]">
                    <DialogHeader>
                        <DialogTitle>Edit Product</DialogTitle>
                        <DialogDescription>
                            Update the details for{' '}
                            <strong>{editProduct?.name}</strong>.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitEdit} className="grid gap-4 py-4">
                        <div className="grid gap-2">
                            <Label htmlFor="edit_name">Name</Label>
                            <Input
                                id="edit_name"
                                value={editData.name}
                                onChange={(e) =>
                                    setEditData('name', e.target.value)
                                }
                            />
                            {editErrors.name && (
                                <span className="text-sm text-red-500">
                                    {editErrors.name}
                                </span>
                            )}
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit_price">Price (₦)</Label>
                            <Input
                                id="edit_price"
                                type="number"
                                step="0.01"
                                value={editData.price}
                                onChange={(e) =>
                                    setEditData('price', e.target.value)
                                }
                            />
                            {editErrors.price && (
                                <span className="text-sm text-red-500">
                                    {editErrors.price}
                                </span>
                            )}
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="edit_type">Type</Label>
                                <select
                                    id="edit_type"
                                    value={editData.type}
                                    onChange={(e) =>
                                        setEditData('type', e.target.value)
                                    }
                                    className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                >
                                    <option value="physical">
                                        Physical Item
                                    </option>
                                    <option value="service">Service</option>
                                </select>
                                {editErrors.type && (
                                    <span className="text-sm text-red-500">
                                        {editErrors.type}
                                    </span>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="edit_category_id">
                                    Category
                                </Label>
                                <select
                                    id="edit_category_id"
                                    value={editData.category_id}
                                    onChange={(e) =>
                                        setEditData(
                                            'category_id',
                                            e.target.value,
                                        )
                                    }
                                    className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                >
                                    <option value="">None</option>
                                    {categories.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit_unit_of_measure_id">
                                Unit of Measure
                            </Label>
                            <select
                                id="edit_unit_of_measure_id"
                                value={editData.unit_of_measure_id}
                                onChange={(e) =>
                                    setEditData(
                                        'unit_of_measure_id',
                                        e.target.value,
                                    )
                                }
                                className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                            >
                                <option value="">None</option>
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name} ({u.abbreviation})
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="mt-2 flex flex-col gap-3 border-t pt-4">
                            <div className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    id="edit_is_inventory_tracked"
                                    checked={editData.is_inventory_tracked}
                                    onChange={(e) =>
                                        setEditData(
                                            'is_inventory_tracked',
                                            e.target.checked,
                                        )
                                    }
                                />
                                <Label htmlFor="edit_is_inventory_tracked">
                                    Track Inventory
                                </Label>
                            </div>
                            <div className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    id="edit_is_active"
                                    checked={editData.is_active}
                                    onChange={(e) =>
                                        setEditData(
                                            'is_active',
                                            e.target.checked,
                                        )
                                    }
                                />
                                <Label htmlFor="edit_is_active">
                                    Status: Active
                                </Label>
                            </div>
                        </div>

                        <div className="mt-4 flex justify-end">
                            <Button
                                type="button"
                                variant="outline"
                                className="mr-2"
                                onClick={() => setEditProduct(null)}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={editProcessing}>
                                Update Product
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

Products.layout = (page: any) => (
    <AdminLayout title="Product Catalog">{page}</AdminLayout>
);
