import { GoodsReceiptForm } from '@/components/admin/procurement/goods-receipt-form';
import type { GoodsReceiptFormOptions } from '@/components/admin/procurement/goods-receipt-types';

interface Props extends GoodsReceiptFormOptions {
    canReceiveNonPo: boolean;
}

export default function GRNCreate(props: Props) {
    return <GoodsReceiptForm {...props} mode="create" />;
}
