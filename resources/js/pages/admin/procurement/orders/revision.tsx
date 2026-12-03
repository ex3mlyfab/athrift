import { PurchaseOrderFormPage } from '@/components/admin/procurement/purchase-order-form';
import type {
    ProductOption,
    PurchaseOrder,
    ReceiptProgress,
    StoreOption,
    SupplierOption,
} from '@/components/admin/procurement/purchase-order-types';

interface Props {
    suppliers: SupplierOption[];
    stores: StoreOption[];
    products: ProductOption[];
    defaultVatRate: string;
    order: PurchaseOrder;
    progress: ReceiptProgress;
}

export default function PurchaseOrderRevision({ order, ...props }: Props) {
    return (
        <PurchaseOrderFormPage
            key={order.id}
            {...props}
            mode="revision"
            order={order}
        />
    );
}
