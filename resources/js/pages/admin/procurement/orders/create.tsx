import { PurchaseOrderFormPage } from '@/components/admin/procurement/purchase-order-form';
import type {
    ProductOption,
    StoreOption,
    SupplierOption,
} from '@/components/admin/procurement/purchase-order-types';

interface Props {
    suppliers: SupplierOption[];
    stores: StoreOption[];
    products: ProductOption[];
    defaultVatRate: string;
}

export default function PurchaseOrderCreate(props: Props) {
    return <PurchaseOrderFormPage {...props} mode="create" />;
}
