import { GoodsReceiptForm } from '@/components/admin/procurement/goods-receipt-form';
import type {
    GoodsReceipt,
    GoodsReceiptFormOptions,
} from '@/components/admin/procurement/goods-receipt-types';

interface Props extends GoodsReceiptFormOptions {
    grn: GoodsReceipt;
    canReceiveNonPo: boolean;
}

export default function GRNEdit(props: Props) {
    return <GoodsReceiptForm {...props} mode="edit" />;
}
