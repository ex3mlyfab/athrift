import { PurchaseOrderFormPage } from '@/components/admin/procurement/purchase-order-form';
import type {
    ProductOption,
    PurchaseOrder,
    StoreOption,
    SupplierOption,
} from '@/components/admin/procurement/purchase-order-types';

interface Props {
    suppliers: SupplierOption[];
    stores: StoreOption[];
    products: ProductOption[];
    defaultVatRate: string;
    order: PurchaseOrder;
}

export default function PurchaseOrderEdit({ order, ...props }: Props) {
    return (
        <PurchaseOrderFormPage
            key={order.id}
            {...props}
            mode="edit"
            order={order}
        />
    );
}
