<script setup lang="ts">
import InvoiceDocumentSheet from '@/components/inventory/InvoiceDocumentSheet.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import CollapsibleStats from '@/components/ui/CollapsibleStats.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import StatCard from '@/components/ui/StatCard.vue';
import StatsToggle from '@/components/ui/StatsToggle.vue';
import { formatCurrency } from '@/composables/useCurrency';
import { useTenant } from '@/composables/useTenant';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertCircle,
    AlertTriangle,
    Boxes,
    Building2,
    Calendar,
    Check,
    CheckCircle2,
    Clock,
    Columns,
    Download,
    ExternalLink,
    Eye,
    FileCheck,
    FileSpreadsheet,
    FileText,
    Loader2,
    Package,
    Plus,
    Printer,
    Receipt,
    RefreshCw,
    Search,
    Send,
    ShieldCheck,
    ShoppingCart,
    Trash2,
    TrendingDown,
    TrendingUp,
    Truck,
    Upload,
    X,
    Zap,
    ZoomIn,
    ZoomOut,
} from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const showStats = ref(false);

interface InvoiceRow {
    id: number;
    invoiceNumber: string;
    cuInvoiceNumber?: string | null;
    cuSerialNumber?: string | null;
    invoiceDate: string;
    taxPin: string | null;
    controlUnitCode: string | null;
    sellerName?: string | null;
    sellerPin?: string | null;
    buyerName?: string | null;
    buyerPin?: string | null;
    currency?: string;
    taxBreakdown?: Record<string, any> | null;
    extractedItems?: any[] | null;
    lookupProvider?: string | null;
    verificationStatus?: string | null;
    importSource?: string | null;
    reviewStatus?: string | null;
    retrievalTimestamp?: string | null;
    subtotal: number;
    taxAmount: number;
    totalAmount: number;
    poExpectedTotal: number;
    varianceAmount: number;
    reconciliationStatus: string;
    status: string;
    filePath: string | null;
    fileName: string;
    mimeType: string;
    fileSize: number;
    hasDocument: boolean;
    verifiedAt: string | null;
    verifiedByName: string;
    notes: string | null;
    supplier: {
        id: number;
        name: string;
        phone?: string | null;
        email?: string | null;
        address?: string | null;
        taxPin?: string | null;
    } | null;
    purchase: {
        id: number;
        poNumber: string;
        lpoNumber?: string;
        documentType: string;
        lpoPurpose?: string | null;
        refNumber: string;
        status: string;
        amount: number;
        orderDate: string;
        itemsDescription: string;
        notes?: string | null;
    } | null;
}

interface ReorderItem {
    id: number;
    name: string;
    sku: string;
    category: string | null;
    currentStock: number;
    reorderLevel: number;
    costPrice: number;
    status: string;
    recent30DaySales: number;
    recommendedReorder: number;
    estimatedReorderCost: number;
}

interface SupplierSpend {
    supplierName: string;
    totalBilled: number;
    invoiceCount: number;
}

const props = defineProps<{
    invoices: InvoiceRow[];
    purchases: any[];
    suppliers: { id: number; name: string }[];
    catalogProducts?: { id: number; name: string; sku?: string; cost_price: number; selling_price: number }[];
    stats: {
        totalInvoices: number;
        totalAmount: number;
        archivedDocs: number;
        verifiedCount: number;
    };
    stockAnalysis: {
        totalProducts: number;
        totalStockUnits: number;
        totalStockValue: number;
        lowStockCount: number;
        outOfStockCount: number;
        reorderAttention: ReorderItem[];
        supplierSpend: SupplierSpend[];
    };
}>();

const { error, success } = useToast();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Inventory & Stock', href: '/inventory' },
    { title: 'Supplier Invoices', href: '/inventory/invoices' },
];

// Active Main Tab: Stored Invoices vs Stock & Order Analysis
const activeMainTab = ref<'invoices' | 'analysis'>('invoices');

// Search & Filter State for Invoices
const searchQuery = ref('');
const statusFilter = ref('ALL');
const supplierFilter = ref('ALL');

const filteredInvoices = computed(() => {
    let list = props.invoices;

    if (statusFilter.value !== 'ALL') {
        list = list.filter((inv) => {
            if (statusFilter.value === 'VERIFIED') return inv.status === 'Verified' || inv.reconciliationStatus === 'MATCHED';
            if (statusFilter.value === 'ATTACHED_ONLY') return inv.reconciliationStatus === 'ATTACHED_ONLY';
            if (statusFilter.value === 'IMPORTED') return inv.importSource === 'AUTOMATIC_LOOKUP' || inv.importSource === 'MANUAL_ENTRY';
            if (statusFilter.value === 'DISCREPANCY') return inv.reconciliationStatus === 'DISCREPANCY' || Math.abs(inv.varianceAmount) > 0;
            return true;
        });
    }

    if (supplierFilter.value !== 'ALL') {
        const supId = Number(supplierFilter.value);
        list = list.filter((inv) => inv.supplier?.id === supId);
    }

    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase().trim();
        list = list.filter((inv) => {
            const invNo = inv.invoiceNumber?.toLowerCase() || '';
            const cuInv = inv.cuInvoiceNumber?.toLowerCase() || '';
            const cuSerial = inv.cuSerialNumber?.toLowerCase() || '';
            const sup = (inv.supplier?.name || inv.sellerName || '')?.toLowerCase();
            const po = inv.purchase?.refNumber?.toLowerCase() || '';
            const pin = (inv.taxPin || inv.sellerPin || '')?.toLowerCase();
            const notes = inv.notes?.toLowerCase() || '';
            return (
                invNo.includes(q) ||
                cuInv.includes(q) ||
                cuSerial.includes(q) ||
                sup.includes(q) ||
                po.includes(q) ||
                pin.includes(q) ||
                notes.includes(q)
            );
        });
    }

    return list;
});

const invoiceColumns = [
    { key: 'invoiceNumber', label: 'Invoice Ref' },
    { key: 'invoiceDate', label: 'Date' },
    { key: 'supplier', label: 'Supplier / Vendor' },
    { key: 'purchase', label: 'Linked Order' },
    { key: 'amount', label: 'Amount (KES)', align: 'right' as const },
    { key: 'document', label: 'Stored Document', align: 'center' as const },
    { key: 'status', label: 'Status', align: 'center' as const },
    { key: 'actions', label: 'Actions', align: 'right' as const },
];

const reorderColumns = [
    { key: 'name', label: 'Product & SKU' },
    { key: 'stockLevel', label: 'Stock vs Reorder Level' },
    { key: 'salesVelocity', label: '30-Day Sales Burn' },
    { key: 'recommended', label: 'Suggested Restock' },
    { key: 'estimatedCost', label: 'Est. Cost (KES)', align: 'right' as const },
    { key: 'actions', label: 'Order Action', align: 'right' as const },
];

// ============================================================
// UPLOAD INVOICE MODAL (PURE FILE UPLOAD - NO CAMERA/SCAN)
// ============================================================
const uploadModalOpen = ref(false);
const isUploading = ref(false);

const uploadForm = ref({
    invoice_number: '',
    invoice_date: new Date().toISOString().slice(0, 10),
    total_amount: null as number | null,
    supplier_id: null as number | null,
    purchase_id: null as number | null,
    tax_pin: '',
    control_unit_code: '',
    notes: '',
});

const selectedFile = ref<File | null>(null);
const fileInputRef = ref<HTMLInputElement | null>(null);

const handleFileSelect = (event: Event) => {
    const target = event.target as HTMLInputElement;
    if (target.files && target.files.length > 0) {
        selectedFile.value = target.files[0];
    }
};

const handleFileDrop = (event: DragEvent) => {
    event.preventDefault();
    if (event.dataTransfer?.files && event.dataTransfer.files.length > 0) {
        selectedFile.value = event.dataTransfer.files[0];
    }
};

const openUploadModal = (preselectedPO: any = null) => {
    uploadForm.value = {
        invoice_number: preselectedPO ? `INV-${preselectedPO.refNumber || preselectedPO.poNumber}` : '',
        invoice_date: new Date().toISOString().slice(0, 10),
        total_amount: preselectedPO ? Number(preselectedPO.amount) : null,
        supplier_id: preselectedPO ? preselectedPO.supplier_id : null,
        purchase_id: preselectedPO ? preselectedPO.id : null,
        tax_pin: '',
        control_unit_code: '',
        notes: '',
    };
    selectedFile.value = null;
    uploadModalOpen.value = true;
};

// Sync PO selection with form
const onPurchaseSelected = () => {
    if (uploadForm.value.purchase_id) {
        const po = props.purchases.find((p) => p.id === uploadForm.value.purchase_id);
        if (po) {
            if (!uploadForm.value.invoice_number) {
                uploadForm.value.invoice_number = `INV-${po.refNumber || po.poNumber}`;
            }
            if (!uploadForm.value.total_amount) {
                uploadForm.value.total_amount = Number(po.amount) || null;
            }
            if (po.supplier_id) {
                uploadForm.value.supplier_id = po.supplier_id;
            }
        }
    }
};

const submitUploadInvoice = () => {
    if (!selectedFile.value) {
        error('File Required', 'Please choose a PDF or image file of the physical invoice.');
        return;
    }
    if (!uploadForm.value.invoice_number.trim()) {
        error('Invoice Number Required', 'Please enter the supplier invoice reference number.');
        return;
    }
    if (!uploadForm.value.total_amount || uploadForm.value.total_amount < 0) {
        error('Total Amount Required', 'Please enter a valid invoice total amount.');
        return;
    }

    isUploading.value = true;
    const formData = new FormData();
    formData.append('invoice_file', selectedFile.value);
    formData.append('invoice_number', uploadForm.value.invoice_number.trim());
    formData.append('invoice_date', uploadForm.value.invoice_date);
    formData.append('total_amount', String(uploadForm.value.total_amount));
    if (uploadForm.value.supplier_id) formData.append('supplier_id', String(uploadForm.value.supplier_id));
    if (uploadForm.value.purchase_id) formData.append('purchase_id', String(uploadForm.value.purchase_id));
    if (uploadForm.value.tax_pin) formData.append('tax_pin', uploadForm.value.tax_pin.trim());
    if (uploadForm.value.control_unit_code) formData.append('control_unit_code', uploadForm.value.control_unit_code.trim());
    if (uploadForm.value.notes) formData.append('notes', uploadForm.value.notes.trim());

    router.post('/inventory/invoices/upload', formData, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            isUploading.value = false;
            uploadModalOpen.value = false;
            selectedFile.value = null;
            success('Invoice Stored', 'Supplier invoice document archived successfully.');
        },
        onError: (errs) => {
            isUploading.value = false;
            error('Upload Failed', (Object.values(errs)[0] as string) || 'Could not upload invoice document.');
        },
    });
};

// ============================================================
// DOCUMENT PREVIEW & DELETE MODALS
// ============================================================
const previewModalOpen = ref(false);
const previewInvoice = ref<InvoiceRow | null>(null);

const openPreview = (row: InvoiceRow) => {
    previewInvoice.value = row;
    previewModalOpen.value = true;
};

const isPdf = computed(() => {
    const fn = previewInvoice.value?.fileName?.toLowerCase() || '';
    return fn.endsWith('.pdf') || previewInvoice.value?.mimeType === 'application/pdf';
});

// 'data' = structured invoice detail view, 'file' = Side-by-Side Matrix
const previewViewMode = ref<'data' | 'file'>('file');

const { currentTenant } = useTenant();

interface InvoiceLineItem {
    index: number;
    name: string;
    sku?: string;
    packageUnit: string;
    packs?: number;
    quantity: number;
    unitPrice: number;
    taxAmount: number;
    lineTotal: number;
}

const invoiceLineItems = computed<InvoiceLineItem[]>(() => {
    const inv = previewInvoice.value;
    if (!inv) return [];

    // 0. Structured extracted/imported line items from KRA lookup or manual import
    if (Array.isArray(inv.extractedItems) && inv.extractedItems.length > 0) {
        return inv.extractedItems.map((item: any, idx: number) => {
            const qty = Number(item.quantity || item.qty || 1);
            const unitPrice = Number(item.unit_price || item.unitPrice || 0);
            const total = Number(item.line_total || item.total || item.lineTotal || qty * unitPrice);
            const tax = Number(item.tax_amount || item.taxAmount || 0);
            return {
                index: idx + 1,
                name: item.name || item.item_description || `Item #${idx + 1}`,
                sku: item.sku || '',
                packageUnit: item.packageUnit || item.unit || 'Pcs',
                packs: item.packs ? Number(item.packs) : undefined,
                quantity: qty,
                unitPrice: unitPrice,
                taxAmount: tax,
                lineTotal: total,
            };
        });
    }

    // 1. Try to parse structured items from purchase.notes (JSON array of line items)
    if (inv.purchase?.notes) {
        try {
            const parsed = JSON.parse(inv.purchase.notes);
            if (Array.isArray(parsed) && parsed.length > 0) {
                return parsed.map((item: any, idx: number) => {
                    const qty = Number(item.quantity || item.total_units || (item.packs || 1) * (item.units_per_pack || 1)) || 1;
                    const unitCost = Number(item.unit_cost || item.cost_price || item.unitPrice || 0);
                    const total = Number(item.total || item.line_total || qty * unitCost) || qty * unitCost;
                    const itemTax = inv.taxAmount > 0 && inv.subtotal > 0 ? Math.round((total / inv.subtotal) * inv.taxAmount * 100) / 100 : 0;
                    return {
                        index: idx + 1,
                        name: item.name || item.product_name || `Procurement Item #${idx + 1}`,
                        sku: item.sku || '',
                        packageUnit: item.package_unit || item.unit || 'Units',
                        packs: item.packs ? Number(item.packs) : undefined,
                        quantity: qty,
                        unitPrice: unitCost,
                        taxAmount: itemTax,
                        lineTotal: total,
                    };
                });
            }
        } catch {
            // Not JSON
        }
    }

    // 2. If purchase has itemsDescription, parse lines/items
    if (inv.purchase?.itemsDescription) {
        const desc = inv.purchase.itemsDescription.trim();
        const parts = desc.includes('\n')
            ? desc.split('\n').filter((p: string) => p.trim())
            : desc.includes(';')
              ? desc.split(';').filter((p: string) => p.trim())
              : [desc];

        if (parts.length > 1) {
            const count = parts.length;
            const approxTotal = inv.subtotal || inv.totalAmount;
            return parts.map((part: string, idx: number) => {
                const cleaned = part.trim();
                return {
                    index: idx + 1,
                    name: cleaned,
                    sku: '',
                    packageUnit: 'Pcs',
                    quantity: 1,
                    unitPrice: approxTotal / count,
                    taxAmount: inv.taxAmount ? inv.taxAmount / count : 0,
                    lineTotal: approxTotal / count,
                };
            });
        } else {
            return [
                {
                    index: 1,
                    name: desc,
                    sku: inv.purchase.refNumber ? `PO Ref: ${inv.purchase.refNumber}` : '',
                    packageUnit: 'Lot / Order',
                    quantity: 1,
                    unitPrice: inv.subtotal || inv.totalAmount,
                    taxAmount: inv.taxAmount,
                    lineTotal: inv.subtotal || inv.totalAmount,
                },
            ];
        }
    }

    // 3. Standalone invoice (direct stock / cash merchant without PO)
    return [
        {
            index: 1,
            name:
                inv.notes && !inv.notes.toLowerCase().includes('physical supplier invoice')
                    ? inv.notes
                    : `Stock Inventory Supplies & Goods (${inv.supplier?.name || 'Local Merchant'})`,
            sku: inv.invoiceNumber,
            packageUnit: 'Batch / Lot',
            quantity: 1,
            unitPrice: inv.subtotal || inv.totalAmount,
            taxAmount: inv.taxAmount,
            lineTotal: inv.subtotal || inv.totalAmount,
        },
    ];
});

const handleEscTrap = (e: KeyboardEvent) => {
    if ((e.key === 'Escape' || e.key === 'Esc') && (previewModalOpen.value || (typeof document !== 'undefined' && document.fullscreenElement))) {
        e.preventDefault();
        e.stopPropagation();
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleEscTrap, true);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleEscTrap, true);
});

const printInvoiceDocument = () => {
    const el = document.getElementById('printable-invoice-sheet');
    if (!el) {
        window.print();
        return;
    }
    const printWindow = window.open('', '_blank', 'width=950,height=1200');
    if (printWindow) {
        const title = previewInvoice.value?.invoiceNumber ? `Invoice_${previewInvoice.value.invoiceNumber}` : 'Tax_Invoice';
        printWindow.document.write(`<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>${title}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 15mm; }
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            color: #0f172a;
            background: #ffffff;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 10px; font-size: 11px; }
        th { background-color: #f1f5f9 !important; font-weight: 700; color: #1e293b; text-transform: uppercase; font-size: 10px; }
        .font-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; }
        .font-bold { font-weight: 700; }
        .font-black { font-weight: 900; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .bg-muted { background-color: #f8fafc !important; }
        .no-print { display: none !important; }
    </style>
</head>
<body>
    ${el.innerHTML}
</body>
</html>`);
        printWindow.document.close();
        printWindow.focus();
        setTimeout(() => {
            printWindow.print();
            printWindow.close();
        }, 300);
    } else {
        window.print();
    }
};

onMounted(() => {
    const urlParams = new URLSearchParams(window.location.search);
    const viewNumber = urlParams.get('view') || urlParams.get('search');
    if (viewNumber) {
        const found = props.invoices.find(
            (i) => i.invoiceNumber.toLowerCase() === viewNumber.toLowerCase() || i.invoiceNumber.toLowerCase().includes(viewNumber.toLowerCase()),
        );
        if (found) {
            openPreview(found);
        }
    }
});

const scanZoom = ref(1);

watch(previewInvoice, () => {
    previewViewMode.value = 'file';
    scanZoom.value = 1;
});

const isVerifyingEtims = ref(false);

const verifyCurrentInvoiceWithEtims = async () => {
    if (!previewInvoice.value) return;
    const inv = previewInvoice.value;
    isVerifyingEtims.value = true;
    try {
        const response = await fetch(`/inventory/invoices/${inv.id}/verify-etims`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie
                        .split('; ')
                        .find((row) => row.startsWith('XSRF-TOKEN='))
                        ?.split('=')[1] || '',
                ),
            },
        });
        const data = await response.json();
        if (data.success && data.is_verified) {
            success('eTIMS Verification Succeeded', data.message || `Invoice ${inv.invoiceNumber} verified on KRA eTIMS.`);
            inv.verificationStatus = 'VALID';
            if (data.invoice?.lookupProvider) inv.lookupProvider = data.invoice.lookupProvider;
            if (data.invoice?.retrievalTimestamp) inv.retrievalTimestamp = data.invoice.retrievalTimestamp;
            if (data.invoice?.extractedItems) inv.extractedItems = data.invoice.extractedItems;
            if (data.invoice?.sellerName) inv.sellerName = data.invoice.sellerName;
            if (data.invoice?.sellerPin) inv.sellerPin = data.invoice.sellerPin;
        } else {
            error('eTIMS Verification Notice', data.message || 'Could not verify with eTIMS. Check credentials or verify on official portal.');
        }
    } catch (e: any) {
        error('eTIMS Request Failed', e?.message || 'Unable to communicate with verification gateway.');
    } finally {
        isVerifyingEtims.value = false;
    }
};

const imgLoadError = ref(false);
const onImgError = () => {
    imgLoadError.value = true;
};
const onImgLoad = () => {
    imgLoadError.value = false;
};

watch(previewInvoice, () => {
    imgLoadError.value = false;
});

// Delete confirmation
const deleteConfirmOpen = ref(false);
const invoiceToDelete = ref<InvoiceRow | null>(null);

const openDeleteConfirm = (row: InvoiceRow) => {
    invoiceToDelete.value = row;
    deleteConfirmOpen.value = true;
};

const confirmDeleteInvoice = () => {
    if (!invoiceToDelete.value) return;
    router.delete(`/inventory/invoices/${invoiceToDelete.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteConfirmOpen.value = false;
            invoiceToDelete.value = null;
            success('Invoice Removed', 'Archived invoice record deleted.');
        },
        onError: () => {
            error('Delete Failed', 'Could not delete invoice record.');
        },
    });
};

// ============================================================
// IMPORT EXISTING INVOICE (AUTOMATIC LOOKUP & MANUAL FALLBACK)
// ============================================================
const importModalOpen = ref(false);
const isSearchingInvoice = ref(false);
const isSavingImport = ref(false);
const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);

if (typeof window !== 'undefined') {
    window.addEventListener('online', () => {
        isOnline.value = true;
    });
    window.addEventListener('offline', () => {
        isOnline.value = false;
    });
}

interface ImportFormItem {
    name: string;
    quantity: number;
    unit_price: number;
    discount: number;
    tax_rate: number;
    tax_amount: number;
    line_total: number;
}

const importItemMode = ref<'summary' | 'detailed'>('summary');
const bulkPasteModalOpen = ref(false);
const bulkPasteText = ref('');
const selectedCatalogProduct = ref('');

const importLookupForm = ref({
    cu_invoice_number: '',
    cu_serial_number: '',
    invoice_date: new Date().toISOString().slice(0, 10),
    seller_pin: '',
});

const importDetailsForm = ref({
    cu_invoice_number: '',
    cu_serial_number: '',
    seller_name: '',
    seller_pin: '',
    buyer_name: '',
    buyer_pin: '',
    invoice_date: new Date().toISOString().slice(0, 10),
    currency: 'KES',
    subtotal: 0,
    tax_amount: 0,
    total_amount: 0,
    payment_reference: '',
    notes: '',
    verification_status: 'UNVERIFIED',
    lookup_provider: 'MANUAL_ENTRY',
    import_source: 'MANUAL_ENTRY',
    retrieval_reference: '',
    override_duplicate: false,
    items: [] as ImportFormItem[],
});

const lookupResult = ref<{
    status: string;
    message: string;
    isVerified: boolean;
    requiresManualFallback: boolean;
    provider?: string;
    officialCheckerUrl?: string;
} | null>(null);

const duplicateWarning = ref<{
    exists: boolean;
    invoiceNumber: string;
    invoiceDate: string;
    totalAmount: number;
    supplierName: string;
    importSource: string;
} | null>(null);

const importStep = ref<'lookup' | 'review' | 'manual'>('lookup');

const importedInvoicesCount = computed(() => {
    return props.invoices.filter((i) => i.importSource === 'AUTOMATIC_LOOKUP' || i.importSource === 'MANUAL_ENTRY').length;
});

const openImportModal = () => {
    importLookupForm.value = {
        cu_invoice_number: '',
        cu_serial_number: '',
        invoice_date: new Date().toISOString().slice(0, 10),
        seller_pin: '',
    };
    importDetailsForm.value = {
        cu_invoice_number: '',
        cu_serial_number: '',
        seller_name: '',
        seller_pin: '',
        buyer_name: currentTenant.value?.name || '',
        buyer_pin: '',
        invoice_date: new Date().toISOString().slice(0, 10),
        currency: 'KES',
        subtotal: 0,
        tax_amount: 0,
        total_amount: 0,
        payment_reference: '',
        notes: '',
        verification_status: 'UNVERIFIED',
        lookup_provider: 'MANUAL_ENTRY',
        import_source: 'MANUAL_ENTRY',
        retrieval_reference: '',
        override_duplicate: false,
        items: [],
    };
    lookupResult.value = null;
    duplicateWarning.value = null;
    importStep.value = 'lookup';
    importModalOpen.value = true;
};

const searchInvoice = async () => {
    const cuInv = importLookupForm.value.cu_invoice_number.trim();
    const cuSerial = importLookupForm.value.cu_serial_number.trim();

    if (!cuInv) {
        error('CU Invoice Number Required', 'Please enter the CU Invoice Number issued on the physical receipt.');
        return;
    }
    if (!cuSerial) {
        error('CU Serial Number Required', 'Please enter the CU Serial Number of the device / register.');
        return;
    }

    isSearchingInvoice.value = true;
    lookupResult.value = null;
    duplicateWarning.value = null;

    try {
        const response = await fetch('/inventory/invoices/lookup', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie
                        .split('; ')
                        .find((row) => row.startsWith('XSRF-TOKEN='))
                        ?.split('=')[1] || '',
                ),
            },
            body: JSON.stringify({
                cu_invoice_number: cuInv,
                cu_serial_number: cuSerial,
                invoice_date: importLookupForm.value.invoice_date || null,
                seller_pin: importLookupForm.value.seller_pin.trim() || null,
            }),
        });

        const data = await response.json();
        isSearchingInvoice.value = false;

        if (data.duplicate) {
            duplicateWarning.value = data.duplicate;
        }

        if (data.result) {
            lookupResult.value = data.result;
            const resData = data.result.data || {};

            importDetailsForm.value = {
                cu_invoice_number: resData.cu_invoice_number || cuInv,
                cu_serial_number: resData.cu_serial_number || cuSerial,
                seller_name: resData.seller_name || '',
                seller_pin: resData.seller_pin || importLookupForm.value.seller_pin.trim() || '',
                buyer_name: resData.buyer_name || currentTenant.value?.name || '',
                buyer_pin: resData.buyer_pin || '',
                invoice_date: resData.invoice_date || importLookupForm.value.invoice_date || new Date().toISOString().slice(0, 10),
                currency: resData.currency || 'KES',
                subtotal: Number(resData.subtotal || 0),
                tax_amount: Number(resData.tax_amount || 0),
                total_amount: Number(resData.total_amount || 0),
                payment_reference: resData.payment_reference || '',
                notes: resData.notes || '',
                verification_status: data.result.status || 'UNVERIFIED',
                lookup_provider: data.result.provider || 'KRA_ETIMS',
                import_source: data.result.isVerified ? 'AUTOMATIC_LOOKUP' : 'MANUAL_ENTRY',
                retrieval_reference: data.result.reference || '',
                override_duplicate: false,
                items: Array.isArray(resData.items)
                    ? resData.items.map((it: any) => ({
                          name: it.name || it.item_description || '',
                          quantity: Number(it.quantity || it.qty || 1),
                          unit_price: Number(it.unit_price || it.price || 0),
                          discount: Number(it.discount || 0),
                          tax_rate: Number(it.tax_rate || 16),
                          tax_amount: Number(it.tax_amount || 0),
                          line_total: Number(it.line_total || it.total || 0),
                      }))
                    : [],
            };

            importStep.value = 'review';
        } else {
            switchToManualEntry();
        }
    } catch {
        isSearchingInvoice.value = false;
        error('Lookup Failed', 'Could not reach verification gateway. You may continue by entering details manually.');
        switchToManualEntry();
    }
};

const switchToManualEntry = () => {
    importStep.value = 'manual';
    importDetailsForm.value.cu_invoice_number = importDetailsForm.value.cu_invoice_number || importLookupForm.value.cu_invoice_number.trim();
    importDetailsForm.value.cu_serial_number = importDetailsForm.value.cu_serial_number || importLookupForm.value.cu_serial_number.trim();
    importDetailsForm.value.invoice_date = importDetailsForm.value.invoice_date || importLookupForm.value.invoice_date;
    importDetailsForm.value.seller_pin = importDetailsForm.value.seller_pin || importLookupForm.value.seller_pin.trim();
    importDetailsForm.value.buyer_name = importDetailsForm.value.buyer_name || currentTenant.value?.name || '';
    importDetailsForm.value.import_source = 'MANUAL_ENTRY';
    importDetailsForm.value.verification_status = 'MANUALLY_ENTERED';

    if (importDetailsForm.value.items.length === 0) {
        addImportItem();
    }
    recalculateTotals();
    if (importDetailsForm.value.cu_invoice_number && importDetailsForm.value.cu_serial_number) {
        checkFormDuplicate();
    }
};

const addImportItem = () => {
    importDetailsForm.value.items.push({
        name: '',
        quantity: 1,
        unit_price: 0,
        discount: 0,
        tax_rate: 16,
        tax_amount: 0,
        line_total: 0,
    });
    recalculateTotals();
};

const removeImportItem = (index: number) => {
    importDetailsForm.value.items.splice(index, 1);
    recalculateTotals();
};

const recalculateTotals = () => {
    if (importItemMode.value === 'summary' && importDetailsForm.value.items.length === 0) {
        return;
    }

    let subtotal = 0;
    let taxTotal = 0;

    importDetailsForm.value.items.forEach((item) => {
        const qty = parseFloat(String(item.quantity)) || 0;
        const price = parseFloat(String(item.unit_price)) || 0;
        const discount = parseFloat(String(item.discount)) || 0;
        const rate = parseFloat(String(item.tax_rate)) || 0;

        const taxable = Math.max(0, qty * price - discount);
        const tax = Math.round(taxable * (rate / 100) * 100) / 100;
        const total = Math.round((taxable + tax) * 100) / 100;

        item.tax_amount = tax;
        item.line_total = total;

        subtotal += taxable;
        taxTotal += tax;
    });

    if (importDetailsForm.value.items.length > 0) {
        importDetailsForm.value.subtotal = Math.round(subtotal * 100) / 100;
        importDetailsForm.value.tax_amount = Math.round(taxTotal * 100) / 100;
        importDetailsForm.value.total_amount = Math.round((subtotal + taxTotal) * 100) / 100;
    }
};

const onTotalAmountDirectInput = () => {
    const tot = parseFloat(String(importDetailsForm.value.total_amount)) || 0;
    if (importItemMode.value === 'summary' && tot > 0) {
        const tax = Math.round(((tot * 0.16) / 1.16) * 100) / 100;
        const sub = Math.round((tot - tax) * 100) / 100;
        importDetailsForm.value.tax_amount = tax;
        importDetailsForm.value.subtotal = sub;
    }
};

const handleAddCatalogProduct = () => {
    if (!selectedCatalogProduct.value) return;
    const prod = props.catalogProducts?.find((p) => p.id === Number(selectedCatalogProduct.value));
    if (!prod) return;

    importDetailsForm.value.items.push({
        name: prod.name,
        quantity: 1,
        unit_price: Number(prod.cost_price || prod.selling_price || 0),
        discount: 0,
        tax_rate: 16,
        tax_amount: 0,
        line_total: 0,
    });
    selectedCatalogProduct.value = '';
    recalculateTotals();
};

const autoFillSampleItems = () => {
    importDetailsForm.value.items = [
        { name: 'Basmati Rice 25kg Bag', quantity: 2, unit_price: 3200, discount: 0, tax_rate: 16, tax_amount: 1024, line_total: 7424 },
        { name: 'Pure Cooking Oil 20L Jerrycan', quantity: 1, unit_price: 6100, discount: 0, tax_rate: 16, tax_amount: 976, line_total: 7076 },
        { name: 'Sugar 50kg Sack', quantity: 1, unit_price: 7200, discount: 0, tax_rate: 16, tax_amount: 1152, line_total: 8352 },
        { name: 'Wheat Flour 12x2kg Bale', quantity: 3, unit_price: 1950, discount: 0, tax_rate: 16, tax_amount: 936, line_total: 6786 },
    ];
    importItemMode.value = 'detailed';
    recalculateTotals();
    success('Sample Items Loaded', '4 items with 16% VAT auto-calculated.');
};

const processBulkPaste = () => {
    if (!bulkPasteText.value.trim()) return;
    const lines = bulkPasteText.value
        .split('\n')
        .map((l) => l.trim())
        .filter(Boolean);
    let addedCount = 0;

    lines.forEach((line) => {
        const sep = line.includes('\t') ? '\t' : line.includes(',') ? ',' : line.includes(';') ? ';' : ' ';
        const parts = line.split(sep).map((p) => p.trim());
        if (parts.length >= 1) {
            const name = parts[0];
            const qty = parseFloat(parts[1]) || 1;
            const price = parseFloat(parts[2]) || 0;
            const taxRate = parseFloat(parts[3]) || 16;

            if (name) {
                importDetailsForm.value.items.push({
                    name,
                    quantity: qty,
                    unit_price: price,
                    discount: 0,
                    tax_rate: taxRate,
                    tax_amount: 0,
                    line_total: 0,
                });
                addedCount++;
            }
        }
    });

    importItemMode.value = 'detailed';
    recalculateTotals();
    bulkPasteText.value = '';
    bulkPasteModalOpen.value = false;
    success('Bulk Import Successful', `Imported ${addedCount} items into invoice table instantly.`);
};

watch(
    () => importDetailsForm.value.items,
    () => {
        recalculateTotals();
    },
    { deep: true },
);

const checkFormDuplicate = async () => {
    const cuInv = importDetailsForm.value.cu_invoice_number.trim();
    const cuSerial = importDetailsForm.value.cu_serial_number.trim();
    if (!cuInv || !cuSerial) {
        return;
    }

    try {
        const response = await fetch('/inventory/invoices/check-duplicate', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie
                        .split('; ')
                        .find((row) => row.startsWith('XSRF-TOKEN='))
                        ?.split('=')[1] || '',
                ),
            },
            body: JSON.stringify({
                cu_invoice_number: cuInv,
                cu_serial_number: cuSerial,
            }),
        });
        const data = await response.json();
        if (data.exists && data.invoice) {
            duplicateWarning.value = {
                exists: true,
                invoiceNumber: data.invoice.invoiceNumber,
                invoiceDate: data.invoice.invoiceDate,
                totalAmount: data.invoice.totalAmount,
                supplierName: data.invoice.supplier,
                importSource: data.invoice.importSource,
            };
        } else {
            duplicateWarning.value = null;
        }
    } catch {
        // silent
    }
};

const submitSaveImportedInvoice = () => {
    const cuInv = importDetailsForm.value.cu_invoice_number.trim();
    const cuSerial = importDetailsForm.value.cu_serial_number.trim();

    if (!cuInv) {
        error('CU Invoice Number Required', 'Please enter CU Invoice Number.');
        return;
    }
    if (!cuSerial) {
        error('CU Serial Number Required', 'Please enter CU Serial Number.');
        return;
    }
    if (!importDetailsForm.value.total_amount || importDetailsForm.value.total_amount <= 0) {
        error('Total Amount Required', 'Please enter a valid invoice total amount or add line items.');
        return;
    }

    if (duplicateWarning.value?.exists && !importDetailsForm.value.override_duplicate) {
        error('Duplicate Detected', 'Please confirm the duplicate override checkbox before proceeding.');
        return;
    }

    isSavingImport.value = true;

    router.post(
        '/inventory/invoices/import',
        {
            cu_invoice_number: cuInv,
            cu_serial_number: cuSerial,
            invoice_date: importDetailsForm.value.invoice_date,
            seller_name: importDetailsForm.value.seller_name.trim() || null,
            seller_pin: importDetailsForm.value.seller_pin.trim() || null,
            buyer_name: importDetailsForm.value.buyer_name.trim() || null,
            buyer_pin: importDetailsForm.value.buyer_pin.trim() || null,
            currency: importDetailsForm.value.currency || 'KES',
            subtotal: importDetailsForm.value.subtotal,
            tax_amount: importDetailsForm.value.tax_amount,
            total_amount: importDetailsForm.value.total_amount,
            items: importDetailsForm.value.items.filter((it) => it.name.trim()),
            payment_reference: importDetailsForm.value.payment_reference.trim() || null,
            notes: importDetailsForm.value.notes.trim() || null,
            verification_status: importDetailsForm.value.verification_status,
            lookup_provider: importDetailsForm.value.lookup_provider,
            import_source: importDetailsForm.value.import_source,
            retrieval_reference: importDetailsForm.value.retrieval_reference || null,
            override_duplicate: importDetailsForm.value.override_duplicate,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                isSavingImport.value = false;
                importModalOpen.value = false;
                success('Invoice Imported', `Existing invoice ${cuInv} has been archived successfully.`);
            },
            onError: (errs) => {
                isSavingImport.value = false;
                error('Import Failed', (Object.values(errs)[0] as string) || 'Could not save imported invoice.');
            },
        },
    );
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Supplier Invoices & Stock Order Analysis" />

        <div class="space-y-6 px-4 py-4 sm:px-6 sm:py-6">
            <!-- Header Section with Navigation Tabs -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">Supplier Invoices &amp; Stock Analysis</h1>
                    <p class="text-xs text-muted-foreground sm:text-sm">
                        Archive supplier invoice softcopies and analyze restocking orders according to inventory movement.
                    </p>
                </div>

                <div class="scrollbar-none flex items-center gap-1.5 overflow-x-auto pb-0.5 sm:overflow-visible sm:pb-0">
                    <Button
                        size="sm"
                        variant="outline"
                        class="shadow-xs h-8 shrink-0 gap-1.5 border-primary/30 px-2.5 text-[11px] font-bold text-primary hover:bg-primary/10 sm:h-9 sm:px-3 sm:text-xs"
                        @click="openImportModal"
                        title="Import Existing Invoice"
                    >
                        <Download class="size-3.5 sm:size-4" />
                        <span class="hidden sm:inline">Import Existing Invoice</span>
                    </Button>

                    <Button
                        size="sm"
                        class="shadow-xs h-8 shrink-0 gap-1.5 bg-primary px-2.5 text-[11px] font-bold sm:h-9 sm:px-3 sm:text-xs"
                        @click="openUploadModal(null)"
                        title="Upload Invoice Document"
                    >
                        <Upload class="size-3.5 sm:size-4" />
                        <span class="hidden sm:inline">Upload Invoice Document</span>
                    </Button>

                    <StatsToggle v-model="showStats" />
                </div>
            </div>

            <!-- View Mode Switcher: Archive vs Order Analysis -->
            <div class="flex items-center gap-2 border-b border-border pb-3">
                <button
                    type="button"
                    :class="[
                        'flex cursor-pointer items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-bold transition-all',
                        activeMainTab === 'invoices'
                            ? 'shadow-xs bg-primary text-primary-foreground'
                            : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                    @click="activeMainTab = 'invoices'"
                >
                    <FileText class="size-4" />
                    <span>Stored Invoices Archive</span>
                    <span class="py-0.2 rounded-full bg-background/20 px-1.5 font-mono text-[10px]">{{ invoices.length }}</span>
                </button>

                <button
                    type="button"
                    :class="[
                        'flex cursor-pointer items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-bold transition-all',
                        activeMainTab === 'analysis'
                            ? 'shadow-xs bg-primary text-primary-foreground'
                            : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                    @click="activeMainTab = 'analysis'"
                >
                    <TrendingUp class="size-4" />
                    <span>Order &amp; Stock Analysis</span>
                    <span
                        v-if="stockAnalysis.lowStockCount > 0"
                        class="py-0.2 animate-pulse rounded-full bg-destructive px-1.5 font-mono text-[10px] text-destructive-foreground"
                    >
                        {{ stockAnalysis.lowStockCount }} alerts
                    </span>
                </button>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 1: STORED INVOICES ARCHIVE -->
            <!-- ============================================================ -->
            <div v-if="activeMainTab === 'invoices'" class="space-y-6">
                <!-- KPI Stat Cards -->
                <CollapsibleStats :open="showStats" grid-class="grid-cols-2 gap-3 md:grid-cols-4">
                    <StatCard
                        title="Stored Invoices"
                        :value="stats.totalInvoices.toString()"
                        description="Physical receipts archived"
                        :icon="Receipt"
                        variant="primary"
                    />

                    <StatCard
                        title="Total Invoiced Value"
                        :value="formatCurrency(stats.totalAmount)"
                        description="Cumulative supplier spend"
                        :icon="FileSpreadsheet"
                        variant="success"
                    />

                    <StatCard
                        title="Archived Documents"
                        :value="stats.archivedDocs.toString()"
                        description="PDFs &amp; image files attached"
                        :icon="FileCheck"
                        variant="info"
                    />

                    <StatCard
                        title="Linked Purchase Orders"
                        :value="stats.verifiedCount.toString()"
                        description="Matched with PO orders"
                        :icon="ShieldCheck"
                        variant="warning"
                    />
                </CollapsibleStats>

                <!-- Filters & Search Toolbar -->
                <div class="shadow-xs flex flex-col gap-3 rounded-xl border border-border bg-card p-3 lg:flex-row lg:items-center lg:justify-between">
                    <!-- Left: Status Filters -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            :class="[
                                'cursor-pointer rounded-lg px-3 py-1.5 text-xs font-semibold transition-all',
                                statusFilter === 'ALL'
                                    ? 'shadow-xs bg-primary text-primary-foreground'
                                    : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            @click="statusFilter = 'ALL'"
                        >
                            All Invoices ({{ invoices.length }})
                        </button>

                        <button
                            type="button"
                            :class="[
                                'cursor-pointer rounded-lg px-3 py-1.5 text-xs font-semibold transition-all',
                                statusFilter === 'VERIFIED'
                                    ? 'shadow-xs bg-primary text-primary-foreground'
                                    : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            @click="statusFilter = 'VERIFIED'"
                        >
                            Matched Orders
                        </button>

                        <button
                            type="button"
                            :class="[
                                'cursor-pointer rounded-lg px-3 py-1.5 text-xs font-semibold transition-all',
                                statusFilter === 'ATTACHED_ONLY'
                                    ? 'shadow-xs bg-indigo-600 text-white'
                                    : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            @click="statusFilter = 'ATTACHED_ONLY'"
                        >
                            Direct Invoices
                        </button>

                        <button
                            type="button"
                            :class="[
                                'cursor-pointer rounded-lg px-3 py-1.5 text-xs font-semibold transition-all',
                                statusFilter === 'IMPORTED'
                                    ? 'shadow-xs bg-amber-600 text-white'
                                    : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            @click="statusFilter = 'IMPORTED'"
                        >
                            Imported ({{ importedInvoicesCount }})
                        </button>
                    </div>

                    <!-- Right: Supplier Select & Search -->
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center sm:justify-end lg:max-w-xl">
                        <select
                            v-model="supplierFilter"
                            class="focus:outline-hidden h-9 cursor-pointer rounded-lg border border-border bg-background px-2.5 py-1 text-xs text-foreground focus:ring-1 focus:ring-primary"
                        >
                            <option value="ALL">All Suppliers</option>
                            <option v-for="sup in suppliers" :key="sup.id" :value="sup.id">
                                {{ sup.name }}
                            </option>
                        </select>

                        <div class="relative flex-1">
                            <Search class="absolute left-3 top-2.5 size-4 text-muted-foreground" />
                            <Input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Search invoice #, vendor, PIN, notes..."
                                class="h-9 w-full rounded-lg border-border bg-muted/20 pl-9 pr-8 text-xs transition-colors hover:bg-muted/30 focus:bg-background"
                            />
                            <button
                                v-if="searchQuery"
                                type="button"
                                class="absolute right-2.5 top-2 cursor-pointer p-0.5 text-muted-foreground hover:text-foreground"
                                @click="searchQuery = ''"
                            >
                                <X class="size-4" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Stored Invoices Table -->
                <div class="space-y-4">
                    <DataTable
                        :columns="invoiceColumns"
                        :data="filteredInvoices"
                        :searchable="false"
                        max-height="max-h-[600px]"
                        :sticky-header="true"
                        :page-size="15"
                    >
                        <!-- Invoice Ref -->
                        <template #cell-invoiceNumber="{ row }">
                            <div class="flex flex-col gap-0.5">
                                <button
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-1.5 text-left font-mono text-xs font-bold text-primary hover:underline"
                                    @click="openPreview(row)"
                                >
                                    <Receipt class="size-3.5 text-primary" />
                                    <span>{{ row.invoiceNumber }}</span>
                                </button>
                                <span v-if="row.taxPin" class="font-mono text-[10px] text-muted-foreground"> PIN: {{ row.taxPin }} </span>
                            </div>
                        </template>

                        <!-- Date -->
                        <template #cell-invoiceDate="{ row }">
                            <div class="flex items-center gap-1 font-mono text-xs text-muted-foreground">
                                <Calendar class="size-3" />
                                <span>{{ row.invoiceDate }}</span>
                            </div>
                        </template>

                        <!-- Supplier -->
                        <template #cell-supplier="{ row }">
                            <div class="flex items-center gap-1.5">
                                <Building2 class="size-3.5 shrink-0 text-muted-foreground" />
                                <span class="max-w-[180px] truncate text-xs font-semibold text-foreground">
                                    {{ row.supplier?.name || 'Local Merchant' }}
                                </span>
                            </div>
                        </template>

                        <!-- Linked Order -->
                        <template #cell-purchase="{ row }">
                            <div v-if="row.purchase">
                                <Badge
                                    variant="outline"
                                    class="gap-1 border-sky-500/30 bg-sky-500/10 font-mono text-[10px] font-semibold text-sky-700 dark:text-sky-300"
                                >
                                    <Truck class="size-2.5" />
                                    <span>{{ row.purchase.refNumber }}</span>
                                </Badge>
                            </div>
                            <span v-else class="text-[11px] text-muted-foreground">Direct Stock</span>
                        </template>

                        <!-- Amount -->
                        <template #cell-amount="{ row }">
                            <div class="font-mono text-xs font-bold text-foreground">
                                {{ formatCurrency(row.totalAmount) }}
                            </div>
                        </template>

                        <!-- Stored Document Softcopy or Fiscal Provenance -->
                        <template #cell-document="{ row }">
                            <div class="flex items-center justify-center">
                                <button
                                    v-if="row.hasDocument"
                                    type="button"
                                    class="shadow-xs inline-flex cursor-pointer items-center gap-1 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-700 transition-colors hover:bg-emerald-500/20 dark:text-emerald-300"
                                    @click="openPreview(row)"
                                    title="View stored softcopy document"
                                >
                                    <FileText class="size-3 text-emerald-600 dark:text-emerald-400" />
                                    <span
                                        >{{ row.fileName?.endsWith('.pdf') ? 'PDF' : 'IMAGE' }} ({{
                                            Math.round((row.fileSize || 0) / 1024)
                                        }}
                                        KB)</span
                                    >
                                </button>
                                <button
                                    v-else-if="row.importSource === 'AUTOMATIC_LOOKUP'"
                                    type="button"
                                    class="shadow-xs inline-flex cursor-pointer items-center gap-1 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-700 transition-colors hover:bg-emerald-500/20 dark:text-emerald-300"
                                    @click="openPreview(row)"
                                    title="View KRA verified fiscal record"
                                >
                                    <CheckCircle2 class="size-3 text-emerald-600 dark:text-emerald-400" />
                                    <span>eTIMS Verified</span>
                                </button>
                                <button
                                    v-else-if="row.importSource === 'MANUAL_ENTRY'"
                                    type="button"
                                    class="shadow-xs inline-flex cursor-pointer items-center gap-1 rounded-md border border-sky-500/30 bg-sky-500/10 px-2 py-0.5 text-[10px] font-bold text-sky-700 transition-colors hover:bg-sky-500/20 dark:text-sky-300"
                                    @click="openPreview(row)"
                                    title="View manually imported record"
                                >
                                    <FileCheck class="size-3 text-sky-600 dark:text-sky-400" />
                                    <span>Manual Import</span>
                                </button>
                                <span v-else class="font-mono text-xs text-muted-foreground">—</span>
                            </div>
                        </template>

                        <!-- Status -->
                        <template #cell-status="{ row }">
                            <div class="flex items-center justify-center">
                                <Badge
                                    :variant="row.reconciliationStatus === 'MATCHED' || row.status === 'Verified' ? 'success' : 'outline'"
                                    class="text-[10px] font-semibold"
                                >
                                    {{ row.reconciliationStatus === 'MATCHED' ? 'Matched PO' : 'Archived' }}
                                </Badge>
                            </div>
                        </template>

                        <!-- Actions -->
                        <template #cell-actions="{ row }">
                            <div class="flex items-center justify-end gap-1.5 whitespace-nowrap">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="h-7 gap-1 border-primary/30 px-2 text-xs font-semibold text-primary hover:bg-primary/10"
                                    @click="openPreview(row)"
                                    title="View Stored Invoice Document"
                                >
                                    <Eye class="size-3" />
                                    <span>View</span>
                                </Button>

                                <a
                                    v-if="row.hasDocument"
                                    :href="`/inventory/invoices/${row.id}/document`"
                                    target="_blank"
                                    download
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                    title="Download File"
                                >
                                    <Download class="size-3.5" />
                                </a>

                                <Button
                                    size="sm"
                                    variant="ghost"
                                    class="h-7 w-7 p-0 text-muted-foreground hover:text-destructive"
                                    @click="openDeleteConfirm(row)"
                                    title="Delete Archived Invoice"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 2: ORDER & STOCK ANALYSIS ("ACCORDING TO HOW STOCK IS GOING") -->
            <!-- ============================================================ -->
            <div v-else class="space-y-6">
                <!-- Stock Health KPI Cards -->
                <CollapsibleStats :open="showStats" grid-class="grid-cols-2 gap-3 md:grid-cols-4">
                    <StatCard
                        title="Total Inventory Valuation"
                        :value="formatCurrency(stockAnalysis.totalStockValue)"
                        description="Active inventory on shelves"
                        :icon="Boxes"
                        variant="primary"
                    />

                    <StatCard
                        title="Total Stock Units"
                        :value="stockAnalysis.totalStockUnits.toLocaleString()"
                        description="Across all catalog products"
                        :icon="Package"
                        variant="success"
                    />

                    <StatCard
                        title="Low Stock Alerts"
                        :value="stockAnalysis.lowStockCount.toString()"
                        description="Items below reorder threshold"
                        :icon="AlertTriangle"
                        :variant="stockAnalysis.lowStockCount > 0 ? 'warning' : 'info'"
                    />

                    <StatCard
                        title="Critical Out of Stock"
                        :value="stockAnalysis.outOfStockCount.toString()"
                        description="Immediate restocking required"
                        :icon="AlertCircle"
                        :variant="stockAnalysis.outOfStockCount > 0 ? 'danger' : 'info'"
                    />
                </CollapsibleStats>

                <!-- Restock Recommendations Table According to Stock Depletion -->
                <div class="shadow-xs space-y-4 rounded-xl border border-border bg-card p-5">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="flex items-center gap-2 text-base font-bold text-foreground">
                                <TrendingDown class="size-4 text-amber-500" />
                                <span>Reorder Analysis According to Stock Depletion</span>
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Prioritized list of products running low or depleted relative to recent sales velocity.
                            </p>
                        </div>

                        <Link
                            href="/purchases"
                            class="shadow-xs inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-bold text-primary-foreground hover:bg-primary/90"
                        >
                            <Plus class="size-3.5" />
                            <span>Create Purchase Order</span>
                        </Link>
                    </div>

                    <div
                        v-if="stockAnalysis.reorderAttention.length === 0"
                        class="rounded-lg border border-dashed border-border p-8 text-center text-xs text-muted-foreground"
                    >
                        <CheckCircle2 class="mx-auto mb-2 size-8 text-emerald-500" />
                        <p class="font-bold text-foreground">Stock Levels Healthy</p>
                        <p>No products are currently under critical reorder levels.</p>
                    </div>

                    <DataTable v-else :columns="reorderColumns" :data="stockAnalysis.reorderAttention" :searchable="false" :page-size="10">
                        <template #cell-name="{ row }">
                            <div>
                                <span class="text-xs font-bold text-foreground">{{ row.name }}</span>
                                <div class="font-mono text-[10px] text-muted-foreground">{{ row.sku }}</div>
                            </div>
                        </template>

                        <template #cell-stockLevel="{ row }">
                            <div class="flex items-center gap-2">
                                <Badge :variant="row.currentStock <= 0 ? 'destructive' : 'warning'" class="text-[10px] font-bold">
                                    {{ row.currentStock <= 0 ? 'OUT OF STOCK' : `${row.currentStock} left` }}
                                </Badge>
                                <span class="font-mono text-[10px] text-muted-foreground"> (Reorder at {{ row.reorderLevel }}) </span>
                            </div>
                        </template>

                        <template #cell-salesVelocity="{ row }">
                            <div class="font-mono text-xs font-bold text-foreground">{{ row.recent30DaySales }} units sold</div>
                            <span class="text-[10px] text-muted-foreground">in last 30 days</span>
                        </template>

                        <template #cell-recommended="{ row }">
                            <div class="font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400">+{{ row.recommendedReorder }} units</div>
                        </template>

                        <template #cell-estimatedCost="{ row }">
                            <div class="font-mono text-xs font-bold text-foreground">
                                {{ formatCurrency(row.estimatedReorderCost) }}
                            </div>
                            <span class="font-mono text-[10px] text-muted-foreground">@ {{ formatCurrency(row.costPrice) }} / unit</span>
                        </template>

                        <template #cell-actions>
                            <Link
                                href="/purchases"
                                class="shadow-xs inline-flex items-center gap-1 rounded-md border border-primary/30 bg-primary/10 px-2 py-1 text-xs font-bold text-primary hover:bg-primary/20"
                            >
                                <ShoppingCart class="size-3" />
                                <span>Order Now</span>
                            </Link>
                        </template>
                    </DataTable>
                </div>

                <!-- Supplier Expenditure & Restock Inflow Breakdown -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div class="shadow-xs space-y-4 rounded-xl border border-border bg-card p-5">
                        <h3 class="flex items-center gap-2 text-sm font-bold text-foreground">
                            <Building2 class="size-4 text-primary" />
                            <span>Supplier Restocking Spend Breakdown</span>
                        </h3>
                        <p class="text-xs text-muted-foreground">Cumulative invoiced volume by supplier to monitor procurement concentration.</p>

                        <div v-if="stockAnalysis.supplierSpend.length === 0" class="p-6 text-center text-xs text-muted-foreground">
                            No stored invoice transactions recorded yet.
                        </div>

                        <div v-else class="space-y-3">
                            <div
                                v-for="(sup, idx) in stockAnalysis.supplierSpend"
                                :key="idx"
                                class="flex items-center justify-between rounded-lg border border-border/60 bg-muted/20 p-3"
                            >
                                <div>
                                    <span class="text-xs font-bold text-foreground">{{ sup.supplierName }}</span>
                                    <div class="text-[10px] text-muted-foreground">
                                        {{ sup.invoiceCount }} invoice{{ sup.invoiceCount > 1 ? 's' : '' }} stored
                                    </div>
                                </div>
                                <div class="text-right">
                                    <span class="font-mono text-xs font-bold text-foreground">{{ formatCurrency(sup.totalBilled) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Restocking Health Summary Card -->
                    <div class="shadow-xs space-y-4 rounded-xl border border-border bg-card p-5">
                        <h3 class="flex items-center gap-2 text-sm font-bold text-foreground">
                            <ShieldCheck class="size-4 text-emerald-600" />
                            <span>Procurement &amp; Order Guidance</span>
                        </h3>

                        <div class="space-y-3 text-xs">
                            <div class="rounded-lg border border-border/60 bg-muted/20 p-3">
                                <span class="block font-bold text-foreground">Stock Replenishment Velocity</span>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">
                                    Invoices stored in this repository feed directly into supplier balances and provide accurate historical cost
                                    baselines for future purchase orders.
                                </p>
                            </div>

                            <div class="rounded-lg border border-border/60 bg-muted/20 p-3">
                                <span class="block font-bold text-foreground">Safety Stock Buffers</span>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">
                                    When items trigger reorder alerts, dispatch orders via Purchase Orders (PO/LPO) to ensure zero stockout
                                    interruptions during business peak hours.
                                </p>
                            </div>

                            <div class="rounded-lg border border-border/60 bg-muted/20 p-3">
                                <span class="block font-bold text-foreground">Audit Trail &amp; Softcopies</span>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">
                                    Uploaded PDF and image invoices remain archived permanently on the server disk for internal storekeeper accounting
                                    and fiscal verification.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================ -->
        <!-- PURE FILE UPLOAD MODAL (NO CAMERA / SCAN) -->
        <!-- ============================================================ -->
        <Dialog :open="uploadModalOpen" @update:open="(v) => (uploadModalOpen = v)">
            <DialogContent class="max-h-[90vh] w-[95vw] max-w-xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-base font-bold">
                        <Upload class="size-5 text-primary" />
                        <span>Upload &amp; Store Supplier Invoice</span>
                    </DialogTitle>
                </DialogHeader>

                <div class="space-y-4 py-2 text-xs">
                    <!-- File Drag & Drop Zone -->
                    <div>
                        <Label class="text-xs font-semibold">Invoice Document File (PDF, PNG, JPG) <span class="text-destructive">*</span></Label>
                        <div
                            class="mt-1 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-border bg-muted/20 p-6 transition-colors hover:border-primary/50 hover:bg-muted/40"
                            @dragover.prevent
                            @drop="handleFileDrop"
                            @click="fileInputRef?.click()"
                        >
                            <input
                                ref="fileInputRef"
                                type="file"
                                accept="application/pdf,image/png,image/jpeg,image/webp"
                                class="hidden"
                                @change="handleFileSelect"
                            />

                            <div v-if="selectedFile" class="flex flex-col items-center text-center">
                                <FileCheck class="mb-2 size-10 text-emerald-600" />
                                <span class="text-xs font-bold text-foreground">{{ selectedFile.name }}</span>
                                <span class="mt-0.5 font-mono text-[10px] text-muted-foreground">
                                    {{ Math.round(selectedFile.size / 1024) }} KB ({{ selectedFile.type || 'Document' }})
                                </span>
                                <button type="button" class="mt-2 text-[10px] font-bold text-primary underline" @click.stop="fileInputRef?.click()">
                                    Change File
                                </button>
                            </div>

                            <div v-else class="flex flex-col items-center text-center">
                                <Upload class="mb-2 size-8 text-muted-foreground" />
                                <span class="text-xs font-bold text-foreground">Click to browse or drop file here</span>
                                <span class="mt-0.5 text-[10px] text-muted-foreground"> Supports PDF, JPG, PNG, WEBP (Max 10MB) </span>
                            </div>
                        </div>
                    </div>

                    <!-- Linked Purchase Order (Optional) -->
                    <div>
                        <Label class="text-xs font-semibold">Link to Purchase Order (Optional)</Label>
                        <select
                            v-model="uploadForm.purchase_id"
                            class="shadow-xs mt-1 h-9 w-full cursor-pointer rounded-md border border-input bg-background px-3 text-xs focus:ring-1 focus:ring-primary"
                            @change="onPurchaseSelected"
                        >
                            <option :value="null">-- Standalone Invoice (Direct Merchant Delivery) --</option>
                            <option v-for="po in purchases" :key="po.id" :value="po.id">
                                {{ po.refNumber }} - {{ po.supplier }} (KES {{ po.amount }})
                            </option>
                        </select>
                    </div>

                    <!-- Invoice Ref & Date -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <Label class="text-xs font-semibold">Invoice Number / Ref <span class="text-destructive">*</span></Label>
                            <Input v-model="uploadForm.invoice_number" placeholder="e.g. INV-2026-904" class="mt-1 font-mono text-xs font-bold" />
                        </div>

                        <div>
                            <Label class="text-xs font-semibold">Invoice Date <span class="text-destructive">*</span></Label>
                            <Input v-model="uploadForm.invoice_date" type="date" class="mt-1 font-mono text-xs" />
                        </div>
                    </div>

                    <!-- Supplier & Total Amount -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <Label class="text-xs font-semibold">Supplier / Merchant</Label>
                            <select
                                v-model="uploadForm.supplier_id"
                                class="shadow-xs mt-1 h-9 w-full cursor-pointer rounded-md border border-input bg-background px-3 text-xs focus:ring-1 focus:ring-primary"
                            >
                                <option :value="null">Direct Cash / Merchant</option>
                                <option v-for="s in suppliers" :key="s.id" :value="s.id">
                                    {{ s.name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-xs font-semibold">Total Invoiced Amount (KES) <span class="text-destructive">*</span></Label>
                            <Input
                                v-model.number="uploadForm.total_amount"
                                type="number"
                                min="0"
                                step="10"
                                placeholder="e.g. 25000"
                                class="mt-1 font-mono text-xs font-bold"
                            />
                        </div>
                    </div>

                    <!-- Optional Tax PIN / KRA Code -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <Label class="text-xs">Supplier Tax PIN (Optional)</Label>
                            <Input v-model="uploadForm.tax_pin" placeholder="e.g. P051234567Z" class="mt-1 font-mono text-xs" />
                        </div>

                        <div>
                            <Label class="text-xs">Notes / Description</Label>
                            <Input v-model="uploadForm.notes" placeholder="e.g. Stock shipment delivery softcopy" class="mt-1 text-xs" />
                        </div>
                    </div>
                </div>

                <DialogFooter class="gap-2 sm:justify-between">
                    <Button variant="ghost" size="sm" @click="uploadModalOpen = false">Cancel</Button>
                    <Button size="sm" class="shadow-xs gap-1.5 bg-primary font-bold" :disabled="isUploading" @click="submitUploadInvoice">
                        <RefreshCw v-if="isUploading" class="size-3.5 animate-spin" />
                        <Upload v-else class="size-3.5" />
                        <span>{{ isUploading ? 'Uploading...' : 'Save & Store Invoice' }}</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ============================================================ -->
        <!-- IMPORT EXISTING INVOICE MODAL (LOOKUP & MANUAL FALLBACK)     -->
        <!-- ============================================================ -->
        <Dialog :open="importModalOpen" @update:open="(v) => (importModalOpen = v)">
            <DialogContent
                class="max-h-[88dvh] w-[calc(100vw-1.25rem)] max-w-sm overflow-y-auto border-border bg-card p-3.5 shadow-2xl sm:max-h-[92vh] sm:w-full sm:max-w-3xl sm:p-6"
            >
                <DialogHeader class="space-y-1.5 border-b border-border pb-3 sm:pb-4">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="flex size-9 items-center justify-center rounded-lg border border-primary/20 bg-primary/10 text-primary">
                                <Download class="size-4" />
                            </div>
                            <div>
                                <DialogTitle class="text-lg font-bold text-foreground">Import Existing Invoice</DialogTitle>
                                <p class="text-xs text-muted-foreground">
                                    Record an existing fiscal invoice using automatic lookup or direct manual entry.
                                </p>
                            </div>
                        </div>
                        <Badge variant="outline" class="gap-1 border-primary/30 bg-primary/5 font-mono text-[10px] text-primary">
                            <ShieldCheck class="size-3" />
                            <span>Fiscal Safety Guaranteed</span>
                        </Badge>
                    </div>

                    <!-- Mode Navigation Tabs: Automatic Lookup vs Direct Manual Entry -->
                    <div class="flex items-center gap-2 pt-3">
                        <button
                            type="button"
                            :class="[
                                'flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all',
                                importStep === 'lookup'
                                    ? 'shadow-xs bg-primary text-primary-foreground'
                                    : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            @click="importStep = 'lookup'"
                        >
                            <Search class="size-3.5" />
                            <span>Automatic Fiscal Lookup</span>
                        </button>
                        <button
                            type="button"
                            :class="[
                                'flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all',
                                importStep === 'manual' || importStep === 'review'
                                    ? 'shadow-xs bg-primary text-primary-foreground'
                                    : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            @click="switchToManualEntry"
                        >
                            <FileCheck class="size-3.5" />
                            <span>Direct Manual Invoice Entry</span>
                            <span v-if="importDetailsForm.items.length > 0" class="py-0.2 rounded-full bg-background/20 px-1.5 font-mono text-[10px]">
                                {{ importDetailsForm.items.length }} items
                            </span>
                        </button>
                    </div>
                </DialogHeader>

                <div class="space-y-5 py-4">
                    <!-- MODE 1: AUTOMATIC FISCAL LOOKUP -->
                    <div v-if="importStep === 'lookup'" class="space-y-4">
                        <div class="space-y-4 rounded-xl border border-border bg-muted/20 p-4">
                            <div class="flex items-center justify-between">
                                <h3 class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    <Search class="size-3.5 text-primary" />
                                    <span>Fiscal Identifiers Lookup</span>
                                </h3>
                                <span
                                    v-if="!isOnline"
                                    class="flex items-center gap-1 rounded bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-600"
                                >
                                    <Clock class="size-3" /> Offline Mode (Manual Fallback Available)
                                </span>
                            </div>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">
                                        CU Invoice Number <span class="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        v-model="importLookupForm.cu_invoice_number"
                                        type="text"
                                        placeholder="e.g. 01100000000000000123"
                                        class="h-9 font-mono text-xs"
                                        :disabled="isSearchingInvoice"
                                        @keydown.enter.prevent="searchInvoice"
                                    />
                                    <span class="text-[10px] text-muted-foreground">Issued control unit invoice number from receipt</span>
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">
                                        CU Serial Number <span class="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        v-model="importLookupForm.cu_serial_number"
                                        type="text"
                                        placeholder="e.g. KRAMW0123456789"
                                        class="h-9 font-mono text-xs"
                                        :disabled="isSearchingInvoice"
                                        @keydown.enter.prevent="searchInvoice"
                                    />
                                    <span class="text-[10px] text-muted-foreground">KRA certified ETR or control unit serial number</span>
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">
                                        Invoice Date <span class="text-[10px] text-muted-foreground">(Optional for lookup)</span>
                                    </Label>
                                    <Input v-model="importLookupForm.invoice_date" type="date" class="h-9 text-xs" :disabled="isSearchingInvoice" />
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">
                                        Seller KRA PIN <span class="text-[10px] text-muted-foreground">(Optional for lookup)</span>
                                    </Label>
                                    <Input
                                        v-model="importLookupForm.seller_pin"
                                        type="text"
                                        placeholder="e.g. P051234567Z"
                                        class="h-9 font-mono text-xs uppercase"
                                        :disabled="isSearchingInvoice"
                                    />
                                </div>
                            </div>

                            <!-- Actions for lookup -->
                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-2">
                                <div class="flex items-center gap-2">
                                    <Button
                                        size="sm"
                                        class="shadow-xs gap-1.5 bg-primary text-xs font-bold"
                                        :disabled="isSearchingInvoice || !importLookupForm.cu_invoice_number || !importLookupForm.cu_serial_number"
                                        @click="searchInvoice"
                                    >
                                        <RefreshCw v-if="isSearchingInvoice" class="size-3.5 animate-spin" />
                                        <Search v-else class="size-3.5" />
                                        <span>{{ isSearchingInvoice ? 'Verifying with Provider...' : 'Find Invoice' }}</span>
                                    </Button>

                                    <Button
                                        size="sm"
                                        variant="outline"
                                        class="text-xs font-semibold"
                                        :disabled="isSearchingInvoice"
                                        @click="switchToManualEntry"
                                    >
                                        <span>Direct Manual Entry Form</span>
                                    </Button>
                                </div>

                                <a
                                    href="https://itax.kra.go.ke/KRA-Portal/invoiceChecker.htm"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary hover:underline"
                                >
                                    <span>Official KRA Invoice Checker</span>
                                    <ExternalLink class="size-3" />
                                </a>
                            </div>
                        </div>

                        <!-- Lookup Result Status Banner if performed -->
                        <div
                            v-if="lookupResult"
                            :class="[
                                'space-y-2 rounded-xl border p-4 text-xs',
                                lookupResult.isVerified
                                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-900 dark:text-emerald-200'
                                    : lookupResult.status === 'INVALID'
                                      ? 'border-destructive/30 bg-destructive/10 text-destructive'
                                      : 'border-sky-500/30 bg-sky-500/10 text-sky-900 dark:text-sky-200',
                            ]"
                        >
                            <div class="flex items-center justify-between font-bold">
                                <span class="flex items-center gap-1.5 text-sm">
                                    <CheckCircle2 v-if="lookupResult.isVerified" class="size-4 text-emerald-600" />
                                    <AlertCircle v-else class="size-4 text-sky-600" />
                                    <span>Status: {{ lookupResult.status }}</span>
                                </span>
                                <span class="font-mono text-[10px] uppercase tracking-wide"
                                    >Provider: {{ lookupResult.provider || 'Internal Gateway' }}</span
                                >
                            </div>
                            <p class="text-xs leading-relaxed">
                                {{ lookupResult.message }}
                            </p>
                            <div class="flex items-center justify-end pt-2">
                                <Button size="sm" class="shadow-xs gap-1.5 bg-primary text-xs font-bold" @click="switchToManualEntry">
                                    <span>Proceed to Review &amp; Manual Entry &rarr;</span>
                                </Button>
                            </div>
                        </div>
                    </div>

                    <!-- MODE 2: DIRECT MANUAL INVOICE ENTRY / REVIEW FORM -->
                    <div v-else class="space-y-5">
                        <!-- Duplicate Warning Banner -->
                        <div
                            v-if="duplicateWarning?.exists"
                            class="space-y-2 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3.5 text-xs text-amber-900 dark:text-amber-200"
                        >
                            <div class="flex items-start gap-2.5">
                                <AlertTriangle class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                                <div class="space-y-1">
                                    <div class="font-bold">Duplicate Invoice Detected</div>
                                    <p class="text-[11px] leading-relaxed">
                                        An invoice with this CU Invoice Number and Serial Number is already recorded in your tenant archive (<strong
                                            >{{ duplicateWarning.invoiceNumber }}</strong
                                        >
                                        dated {{ duplicateWarning.invoiceDate }} for {{ formatCurrency(duplicateWarning.totalAmount) }}).
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 pl-6 pt-1">
                                <input
                                    id="override_dup_check"
                                    v-model="importDetailsForm.override_duplicate"
                                    type="checkbox"
                                    class="size-4 rounded border-amber-400 text-amber-600 focus:ring-amber-500"
                                />
                                <label for="override_dup_check" class="cursor-pointer text-[11px] font-semibold">
                                    I confirm this is intentional and want to save this record anyway
                                </label>
                            </div>
                        </div>

                        <!-- 1. Fiscal Identifiers -->
                        <div class="space-y-3 rounded-xl border border-border bg-muted/20 p-4">
                            <div class="flex items-center justify-between border-b border-border/60 pb-2">
                                <h3 class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    <Receipt class="size-3.5 text-primary" />
                                    <span>1. Fiscal Identifiers &amp; Date</span>
                                </h3>
                                <Badge variant="outline" class="font-mono text-[10px]">
                                    {{ importDetailsForm.import_source === 'AUTOMATIC_LOOKUP' ? 'Fiscal Verified' : 'Manual Entry' }}
                                </Badge>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">
                                        CU Invoice Number <span class="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        v-model="importDetailsForm.cu_invoice_number"
                                        type="text"
                                        placeholder="e.g. 01100000000000000123"
                                        class="h-9 font-mono text-xs"
                                        @blur="checkFormDuplicate"
                                    />
                                    <span class="text-[10px] text-muted-foreground">Original issued CU invoice number</span>
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">
                                        CU Serial Number <span class="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        v-model="importDetailsForm.cu_serial_number"
                                        type="text"
                                        placeholder="e.g. KRAMW0123456789"
                                        class="h-9 font-mono text-xs"
                                        @blur="checkFormDuplicate"
                                    />
                                    <span class="text-[10px] text-muted-foreground">Control unit / ETR serial number</span>
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">
                                        Invoice Date <span class="text-destructive">*</span>
                                    </Label>
                                    <Input v-model="importDetailsForm.invoice_date" type="date" class="h-9 text-xs" />
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">Currency</Label>
                                    <Input v-model="importDetailsForm.currency" type="text" class="h-9 font-mono text-xs" readonly />
                                </div>
                            </div>
                        </div>

                        <!-- 2. Trading Parties -->
                        <div class="space-y-3 rounded-xl border border-border bg-muted/20 p-4">
                            <div class="border-b border-border/60 pb-2">
                                <h3 class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    <Building2 class="size-3.5 text-primary" />
                                    <span>2. Trading Parties Information</span>
                                </h3>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">Seller / Merchant Name</Label>
                                    <Input
                                        v-model="importDetailsForm.seller_name"
                                        type="text"
                                        placeholder="e.g. Acme Supplies Ltd"
                                        class="h-9 text-xs"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">Seller KRA PIN</Label>
                                    <Input
                                        v-model="importDetailsForm.seller_pin"
                                        type="text"
                                        placeholder="e.g. P051234567Z"
                                        class="h-9 font-mono text-xs uppercase"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">Buyer Name</Label>
                                    <Input v-model="importDetailsForm.buyer_name" type="text" placeholder="Your Business Name" class="h-9 text-xs" />
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold text-foreground">Buyer KRA PIN</Label>
                                    <Input
                                        v-model="importDetailsForm.buyer_pin"
                                        type="text"
                                        placeholder="e.g. P059876543A"
                                        class="h-9 font-mono text-xs uppercase"
                                    />
                                </div>

                                <div class="space-y-1.5 sm:col-span-2">
                                    <Label class="text-xs font-semibold text-foreground">Payment Reference (Optional)</Label>
                                    <Input
                                        v-model="importDetailsForm.payment_reference"
                                        type="text"
                                        placeholder="e.g. M-Pesa Code / Cheque # / EFT Reference"
                                        class="h-9 text-xs"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- 3. Line Items Breakdown & Real-Time Calculation -->
                        <div class="space-y-3 rounded-xl border border-border bg-muted/20 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-2">
                                <div>
                                    <h3 class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                        <ShoppingCart class="size-3.5 text-primary" />
                                        <span>3. Invoice Totals &amp; Item Breakdown</span>
                                    </h3>
                                    <div class="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                                        <Badge
                                            variant="outline"
                                            class="h-4 border-primary/30 px-1 text-[9px] font-bold uppercase tracking-wide text-primary"
                                        >
                                            {{ importItemMode === 'summary' ? 'Fast Summary' : 'Itemized Lines' }}
                                        </Badge>
                                        <span>
                                            {{
                                                importItemMode === 'summary'
                                                    ? 'Type total invoice amount directly — no typing individual items.'
                                                    : 'Enter, paste, or select catalog items with auto-computed VAT.'
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Mode Selector Tabs -->
                                <div class="shadow-xs inline-flex rounded-lg border border-border bg-background p-0.5 text-xs font-semibold">
                                    <button
                                        type="button"
                                        :class="[
                                            'flex cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-1 text-[11px] transition-all',
                                            importItemMode === 'summary'
                                                ? 'shadow-xs bg-primary font-bold text-primary-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        ]"
                                        @click="importItemMode = 'summary'"
                                    >
                                        <Zap class="size-3" />
                                        <span>Fast Summary</span>
                                        <Badge
                                            :variant="importItemMode === 'summary' ? 'secondary' : 'outline'"
                                            class="h-4 px-1 text-[9px] font-semibold"
                                        >
                                            Totals Only
                                        </Badge>
                                    </button>
                                    <button
                                        type="button"
                                        :class="[
                                            'flex cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-1 text-[11px] transition-all',
                                            importItemMode === 'detailed'
                                                ? 'shadow-xs bg-primary font-bold text-primary-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        ]"
                                        @click="importItemMode = 'detailed'"
                                    >
                                        <Package class="size-3" />
                                        <span>Itemized Lines</span>
                                        <Badge
                                            :variant="importItemMode === 'detailed' ? 'secondary' : 'outline'"
                                            class="h-4 px-1 text-[9px] font-semibold"
                                        >
                                            {{ importDetailsForm.items.length }}
                                        </Badge>
                                    </button>
                                </div>
                            </div>

                            <!-- Fast Summary Mode Banner -->
                            <div v-if="importItemMode === 'summary'" class="space-y-2 rounded-xl border border-primary/20 bg-primary/5 p-3.5">
                                <div class="flex items-start gap-2.5">
                                    <div class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <Zap class="size-4" />
                                    </div>
                                    <div class="text-xs">
                                        <p class="font-bold text-foreground">Save Time: Typing 5 or 100 items is completely optional!</p>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            For already-issued supplier invoices, simply type the <strong>Total Amount Invoiced</strong> below. The
                                            system automatically calculates 16% VAT and subtotal in seconds.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- Itemized Mode Toolbar & Table -->
                            <div v-if="importItemMode === 'detailed'" class="space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card p-2">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            class="h-7 gap-1 text-[11px] font-bold"
                                            @click="addImportItem"
                                        >
                                            <Plus class="size-3 text-primary" />
                                            <span>Add Item</span>
                                        </Button>

                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            class="h-7 gap-1.5 border-primary/30 text-[11px] font-bold text-primary hover:bg-primary/10"
                                            @click="bulkPasteModalOpen = true"
                                            title="Paste rows from Excel, Google Sheets, or CSV text"
                                        >
                                            <FileSpreadsheet class="size-3.5" />
                                            <span>Bulk Paste</span>
                                            <Badge variant="secondary" class="h-4 px-1 text-[9px] font-medium">Excel / CSV</Badge>
                                        </Button>

                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            class="h-7 gap-1.5 text-[11px] font-semibold text-muted-foreground hover:text-foreground"
                                            @click="autoFillSampleItems"
                                            title="Fill sample items with 1 click"
                                        >
                                            <CheckCircle2 class="size-3.5" />
                                            <span>Sample Items</span>
                                        </Button>
                                    </div>

                                    <!-- Quick Catalog Product Selector -->
                                    <div v-if="props.catalogProducts && props.catalogProducts.length > 0" class="flex items-center gap-1">
                                        <select
                                            v-model="selectedCatalogProduct"
                                            class="h-7 max-w-[170px] rounded-md border border-border bg-background px-2 text-[11px] font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-primary"
                                            @change="handleAddCatalogProduct"
                                        >
                                            <option value="">+ Add from Catalog...</option>
                                            <option v-for="p in props.catalogProducts" :key="p.id" :value="p.id">
                                                {{ p.name }} (KES {{ p.cost_price }})
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <div
                                    v-if="importDetailsForm.items.length === 0"
                                    class="rounded-lg border border-dashed border-border p-4 text-center"
                                >
                                    <p class="text-xs text-muted-foreground">
                                        No items yet. Click <strong>"Bulk Paste from Excel"</strong> to import up to 100 items at once, or click
                                        <strong>"Add Item"</strong>.
                                    </p>
                                </div>

                                <div v-else class="overflow-x-auto rounded-lg border border-border bg-card">
                                    <table class="w-full text-left text-xs">
                                        <thead class="border-b border-border bg-muted/50 font-semibold text-muted-foreground">
                                            <tr>
                                                <th class="min-w-[160px] p-2">Item Description</th>
                                                <th class="w-20 p-2 text-right">Quantity</th>
                                                <th class="w-24 p-2 text-right">Unit Price</th>
                                                <th class="w-20 p-2 text-right">VAT %</th>
                                                <th class="w-24 p-2 text-right">Tax (KES)</th>
                                                <th class="w-28 p-2 text-right">Line Total</th>
                                                <th class="w-10 p-2 text-center"></th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border">
                                            <tr v-for="(item, idx) in importDetailsForm.items" :key="idx" class="hover:bg-muted/10">
                                                <td class="p-1.5">
                                                    <Input v-model="item.name" type="text" placeholder="e.g. Sugar 1kg" class="h-7 text-xs" />
                                                </td>
                                                <td class="p-1.5">
                                                    <Input
                                                        v-model="item.quantity"
                                                        type="number"
                                                        min="0.01"
                                                        step="any"
                                                        class="h-7 text-right font-mono text-xs font-semibold"
                                                        @input="recalculateTotals"
                                                    />
                                                </td>
                                                <td class="p-1.5">
                                                    <Input
                                                        v-model="item.unit_price"
                                                        type="number"
                                                        min="0"
                                                        step="any"
                                                        class="h-7 text-right font-mono text-xs font-semibold"
                                                        @input="recalculateTotals"
                                                    />
                                                </td>
                                                <td class="p-1.5">
                                                    <Input
                                                        v-model="item.tax_rate"
                                                        type="number"
                                                        min="0"
                                                        max="100"
                                                        class="h-7 text-right font-mono text-xs"
                                                        @input="recalculateTotals"
                                                    />
                                                </td>
                                                <td class="p-1.5 text-right font-mono text-xs text-muted-foreground">
                                                    {{ formatCurrency(item.tax_amount) }}
                                                </td>
                                                <td class="p-1.5 text-right font-mono font-bold text-foreground">
                                                    {{ formatCurrency(item.line_total) }}
                                                </td>
                                                <td class="p-1.5 text-center">
                                                    <button
                                                        type="button"
                                                        class="cursor-pointer p-1 text-muted-foreground transition-colors hover:text-destructive"
                                                        title="Remove item"
                                                        @click="removeImportItem(idx)"
                                                    >
                                                        <Trash2 class="size-3.5" />
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Totals Summary & Manual Adjustment -->
                            <div class="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-border bg-card p-3 sm:grid-cols-3">
                                <div class="space-y-1">
                                    <Label class="text-xs font-semibold text-foreground">Subtotal (Excl. Tax)</Label>
                                    <Input v-model="importDetailsForm.subtotal" type="number" step="0.01" class="h-8 font-mono text-xs font-bold" />
                                    <span class="text-[10px] text-muted-foreground">Net goods value</span>
                                </div>

                                <div class="space-y-1">
                                    <Label class="text-xs font-semibold text-foreground">Tax Amount (VAT)</Label>
                                    <Input v-model="importDetailsForm.tax_amount" type="number" step="0.01" class="h-8 font-mono text-xs font-bold" />
                                    <span class="text-[10px] text-muted-foreground">Cumulative VAT</span>
                                </div>

                                <div class="space-y-1">
                                    <Label class="text-xs font-bold text-primary">Total Amount Invoiced *</Label>
                                    <Input
                                        v-model="importDetailsForm.total_amount"
                                        type="number"
                                        step="0.01"
                                        class="h-8 font-mono text-xs font-black text-primary"
                                        @input="onTotalAmountDirectInput"
                                    />
                                    <span class="text-[10px] text-muted-foreground">Gross invoice amount (auto-computes VAT)</span>
                                </div>
                            </div>
                        </div>

                        <!-- 4. Notes & Financial Safety Callout -->
                        <div class="space-y-3">
                            <div class="space-y-1.5">
                                <Label class="text-xs font-semibold text-foreground">Internal Notes &amp; Observations</Label>
                                <Input
                                    v-model="importDetailsForm.notes"
                                    type="text"
                                    placeholder="e.g. Paper invoice receipt archived into database"
                                    class="h-8 text-xs"
                                />
                            </div>

                            <div class="flex items-center gap-2 rounded-lg border border-border bg-muted/30 p-2.5 text-[11px] text-muted-foreground">
                                <ShieldCheck class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                <span>
                                    <strong>Financial Safety Guard:</strong> Saving this invoice archives it for recordkeeping in your tenant
                                    database. It does not create a sale, will not increase revenue, and will not alter stock levels.
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <DialogFooter class="flex flex-col gap-3 border-t border-border pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="text-[11px] text-muted-foreground">
                        <span
                            v-if="!importDetailsForm.cu_invoice_number || !importDetailsForm.cu_serial_number"
                            class="font-medium text-amber-600 dark:text-amber-400"
                        >
                            * Enter CU Invoice # &amp; CU Serial # to save
                        </span>
                        <span
                            v-else-if="!importDetailsForm.total_amount || importDetailsForm.total_amount <= 0"
                            class="font-medium text-amber-600 dark:text-amber-400"
                        >
                            * Add items or specify total amount to save
                        </span>
                    </div>

                    <div class="flex items-center justify-end gap-2">
                        <Button variant="ghost" size="sm" @click="importModalOpen = false">Cancel</Button>
                        <Button
                            size="sm"
                            class="shadow-xs gap-1.5 bg-primary font-bold"
                            :disabled="
                                isSavingImport ||
                                !importDetailsForm.cu_invoice_number ||
                                !importDetailsForm.cu_serial_number ||
                                !importDetailsForm.total_amount ||
                                importDetailsForm.total_amount <= 0 ||
                                (duplicateWarning?.exists && !importDetailsForm.override_duplicate)
                            "
                            @click="submitSaveImportedInvoice"
                        >
                            <RefreshCw v-if="isSavingImport" class="size-3.5 animate-spin" />
                            <Download v-else class="size-3.5" />
                            <span>{{ isSavingImport ? 'Saving...' : 'Save Imported Invoice' }}</span>
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ============================================================ -->
        <!-- INVOICE PREVIEW MODAL — PROFESSIONAL TABULAR DOCUMENT        -->
        <!-- ============================================================ -->
        <Dialog :open="previewModalOpen" @update:open="(v) => (previewModalOpen = v)">
            <DialogContent
                class="flex max-h-[90vh] w-[92vw] max-w-6xl flex-col overflow-hidden border-border bg-card p-0 shadow-2xl xl:max-w-7xl"
                @escape-key-down.prevent
                @pointer-down-outside.prevent
                @keydown.esc.prevent.stop
            >
                <!-- Modal Toolbar Header -->
                <div
                    class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/40 px-3.5 py-2.5 sm:gap-3 sm:px-6 sm:py-3.5"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-primary/20 bg-primary/10 text-primary">
                            <Receipt class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <DialogTitle class="flex flex-wrap items-center gap-2 text-base font-bold text-foreground">
                                <span class="font-mono tracking-tight">{{ previewInvoice?.invoiceNumber }}</span>
                                <Badge
                                    :variant="previewInvoice?.reconciliationStatus === 'MATCHED' ? 'success' : 'outline'"
                                    class="flex items-center gap-1 text-[10px] font-semibold"
                                >
                                    <Check v-if="previewInvoice?.reconciliationStatus === 'MATCHED'" class="size-3" />
                                    <span>{{
                                        previewInvoice?.reconciliationStatus === 'MATCHED' ? 'Matched PO' : previewInvoice?.status || 'Archived'
                                    }}</span>
                                </Badge>
                                <span class="rounded bg-primary/10 px-2 py-0.5 font-mono text-[10px] font-bold uppercase tracking-wider text-primary">
                                    Tax Invoice Document
                                </span>
                            </DialogTitle>
                            <p class="mt-0.5 truncate text-xs text-muted-foreground">
                                Supplier: <strong class="text-foreground">{{ previewInvoice?.supplier?.name || 'Local / Cash Merchant' }}</strong>
                                <span v-if="previewInvoice?.purchase" class="ml-2 border-l border-border pl-2">
                                    Order Ref:
                                    <strong class="font-mono text-sky-700 dark:text-sky-300">{{ previewInvoice?.purchase?.refNumber }}</strong>
                                </span>
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
                        <!-- Switcher between Side-by-Side Matrix & Full Document Sheet -->
                        <div class="shadow-xs inline-flex rounded-lg border border-border bg-background p-0.5 text-xs font-semibold">
                            <button
                                type="button"
                                :class="[
                                    'flex cursor-pointer items-center gap-1.5 rounded-md px-3 py-1 transition-all',
                                    previewViewMode === 'file'
                                        ? 'shadow-xs bg-primary font-bold text-primary-foreground'
                                        : 'text-muted-foreground hover:text-foreground',
                                ]"
                                @click="previewViewMode = 'file'"
                            >
                                <Columns class="size-3.5" />
                                Side-by-Side Matrix
                            </button>
                            <button
                                type="button"
                                :class="[
                                    'flex cursor-pointer items-center gap-1.5 rounded-md px-3 py-1 transition-all',
                                    previewViewMode === 'data'
                                        ? 'shadow-xs bg-primary font-bold text-primary-foreground'
                                        : 'text-muted-foreground hover:text-foreground',
                                ]"
                                @click="previewViewMode = 'data'"
                            >
                                <FileText class="size-3.5" />
                                Document Sheet
                            </button>
                        </div>

                        <!-- Print / Save PDF -->
                        <Button
                            size="sm"
                            variant="outline"
                            class="shadow-xs h-8 gap-1.5 border-border text-xs font-semibold"
                            @click="printInvoiceDocument"
                            title="Print or Save PDF of this tabular document"
                        >
                            <Printer class="size-3.5 text-primary" />
                            <span>Print / PDF</span>
                        </Button>

                        <!-- Download File if softcopy exists -->
                        <a
                            v-if="previewInvoice?.hasDocument"
                            :href="`/inventory/invoices/${previewInvoice?.id}/document`"
                            target="_blank"
                            download
                            class="shadow-xs inline-flex h-8 items-center gap-1 rounded-lg border border-border bg-background px-2.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                            title="Download original softcopy attachment"
                        >
                            <Download class="size-3.5 text-muted-foreground" />
                            <span class="hidden sm:inline">Download</span>
                        </a>
                    </div>
                </div>

                <!-- Modal Body Canvas -->
                <div class="max-h-[78vh] flex-1 overflow-y-auto bg-muted/20 p-4 sm:p-5">
                    <div v-if="previewInvoice">
                        <!-- ── TAB 1: FULL TABULAR INVOICE DOCUMENT ─────────────────── -->
                        <div v-if="previewViewMode === 'data'">
                            <InvoiceDocumentSheet
                                id="printable-invoice-sheet"
                                :invoice="previewInvoice"
                                :line-items="invoiceLineItems"
                                :tenant="currentTenant"
                            />
                        </div>

                        <!-- ── TAB 2: SIDE-BY-SIDE MATRIX WITH COMPLETE TABULAR BREAKDOWN ───────────────────── -->
                        <div v-else class="space-y-4">
                            <!-- Top Toolbar: Zoom & File Controls -->
                            <div
                                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-card px-4 py-2.5 text-xs"
                            >
                                <div class="flex items-center gap-2">
                                    <span class="flex items-center gap-1.5 font-bold text-foreground">
                                        <Eye class="size-3.5 text-primary" />
                                        <span>{{
                                            previewInvoice.hasDocument
                                                ? 'Physical Scan & Reconciliation Matrix'
                                                : 'Official Fiscal Document & Reconciliation Matrix'
                                        }}</span>
                                    </span>
                                    <Badge variant="outline" class="font-mono text-[10px]">
                                        {{
                                            previewInvoice.hasDocument
                                                ? `${previewInvoice.fileName} (${Math.round((previewInvoice.fileSize || 0) / 1024)} KB)`
                                                : `CU: ${previewInvoice.cuInvoiceNumber || previewInvoice.invoiceNumber}`
                                        }}
                                    </Badge>
                                </div>

                                <div class="flex items-center gap-2">
                                    <!-- Zoom Controls -->
                                    <div class="flex items-center gap-1 border-r border-border pr-2">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-7 w-7 p-0"
                                            @click="scanZoom = Math.max(0.5, scanZoom - 0.2)"
                                            title="Zoom Out"
                                        >
                                            <ZoomOut class="size-3.5" />
                                        </Button>
                                        <span class="w-10 text-center font-mono text-[11px] text-muted-foreground"
                                            >{{ Math.round(scanZoom * 100) }}%</span
                                        >
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-7 w-7 p-0"
                                            @click="scanZoom = Math.min(2.5, scanZoom + 0.2)"
                                            title="Zoom In"
                                        >
                                            <ZoomIn class="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-7 w-7 p-0 text-muted-foreground hover:text-foreground"
                                            @click="scanZoom = 1"
                                            title="Reset Zoom"
                                        >
                                            <RefreshCw class="size-3" />
                                        </Button>
                                    </div>

                                    <!-- Open in new tab -->
                                    <a
                                        :href="`/inventory/invoices/${previewInvoice.id}/document`"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="shadow-xs inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-semibold text-primary hover:bg-muted"
                                    >
                                        <ExternalLink class="size-3.5" />
                                        Open File
                                    </a>
                                </div>
                            </div>

                            <!-- Split Screen Layout: Clean Document Sheet on Left, Full Invoice Info Matrix on Right -->
                            <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-12">
                                <!-- LEFT COLUMN: High-Res Invoice Document Preview (lg:col-span-6) -->
                                <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-sm lg:col-span-6">
                                    <div class="flex items-center justify-between border-b border-border bg-muted/40 px-3.5 py-2 text-xs">
                                        <div class="flex items-center gap-1.5 font-bold text-foreground">
                                            <FileText class="size-3.5 text-primary" />
                                            <span>Invoice Document Preview</span>
                                            <Badge variant="outline" class="ml-1 font-mono text-[10px]">
                                                {{ previewInvoice.invoiceNumber }}
                                            </Badge>
                                        </div>
                                        <a
                                            :href="`/inventory/invoices/${previewInvoice.id}/document?raw=1`"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary hover:underline"
                                            title="Open raw uploaded file"
                                        >
                                            <ExternalLink class="size-3" />
                                            <span>Raw Upload File</span>
                                        </a>
                                    </div>

                                    <!-- Rendered Official Invoice Document Sheet (Native Vue Component, Exact Match With Tab 1) -->
                                    <div class="h-[70vh] overflow-y-auto rounded-b-xl bg-slate-100 p-3 dark:bg-slate-900/60">
                                        <div
                                            :style="{
                                                transform: `scale(${scanZoom})`,
                                                transformOrigin: 'top center',
                                                transition: 'transform 0.15s ease',
                                            }"
                                        >
                                            <InvoiceDocumentSheet
                                                :invoice="previewInvoice"
                                                :line-items="invoiceLineItems"
                                                :tenant="currentTenant"
                                                :compact="true"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <!-- RIGHT COLUMN: Structured Tabular Info (lg:col-span-6) -->
                                <div class="space-y-4 lg:col-span-6">
                                    <!-- 1. Supplier Invoice Header -->
                                    <div class="space-y-3 rounded-xl border border-border bg-card p-4">
                                        <div class="flex items-center justify-between">
                                            <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-foreground">
                                                <Receipt class="size-3.5 text-primary" />
                                                <span>Supplier Invoice Header</span>
                                            </div>
                                            <Badge
                                                :variant="previewInvoice.reconciliationStatus === 'MATCHED' ? 'success' : 'outline'"
                                                class="flex items-center gap-1 text-[10px]"
                                            >
                                                <Check v-if="previewInvoice.reconciliationStatus === 'MATCHED'" class="size-3" />
                                                <span>{{
                                                    previewInvoice.reconciliationStatus === 'MATCHED'
                                                        ? 'Matched with PO'
                                                        : previewInvoice.status || 'Verified'
                                                }}</span>
                                            </Badge>
                                        </div>

                                        <div class="grid grid-cols-2 gap-2.5 text-xs sm:grid-cols-3">
                                            <div class="rounded-lg border border-border bg-muted/20 p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">Invoice #</span>
                                                <span class="mt-0.5 block font-mono font-bold text-foreground">{{
                                                    previewInvoice.invoiceNumber
                                                }}</span>
                                            </div>
                                            <div class="rounded-lg border border-border bg-muted/20 p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">Issue Date</span>
                                                <span class="mt-0.5 block font-mono text-foreground">{{ previewInvoice.invoiceDate }}</span>
                                            </div>
                                            <div class="rounded-lg border border-border bg-muted/20 p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">Tax PIN / TIN</span>
                                                <span class="mt-0.5 block font-mono text-foreground">{{
                                                    previewInvoice.supplier?.taxPin || previewInvoice.taxPin || '—'
                                                }}</span>
                                            </div>
                                            <div class="col-span-2 rounded-lg border border-border bg-muted/20 p-2.5 sm:col-span-1">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">Supplier / Vendor</span>
                                                <span class="mt-0.5 block truncate font-semibold text-foreground">{{
                                                    previewInvoice.supplier?.name || 'Local Merchant'
                                                }}</span>
                                            </div>
                                            <div v-if="previewInvoice.purchase" class="rounded-lg border border-border bg-muted/20 p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">Linked PO Ref</span>
                                                <span class="mt-0.5 block font-mono font-bold text-sky-700 dark:text-sky-300">{{
                                                    previewInvoice.purchase.refNumber
                                                }}</span>
                                            </div>
                                            <div v-if="previewInvoice.controlUnitCode" class="rounded-lg border border-border bg-muted/20 p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">CU Fiscal Code</span>
                                                <span class="mt-0.5 block font-mono text-foreground">{{ previewInvoice.controlUnitCode }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- 2. Itemized Matching Line Items Table -->
                                    <div class="space-y-2 rounded-xl border border-border bg-card p-4">
                                        <div class="flex items-center justify-between">
                                            <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-foreground">
                                                <Package class="size-3.5 text-primary" />
                                                <span>Itemized Line Items Table</span>
                                            </div>
                                            <span class="font-mono text-[10px] text-muted-foreground">
                                                {{ invoiceLineItems.length }} {{ invoiceLineItems.length === 1 ? 'Item' : 'Items' }}
                                            </span>
                                        </div>

                                        <div class="overflow-x-auto rounded-lg border border-border">
                                            <table class="w-full text-left text-xs">
                                                <thead
                                                    class="border-b border-border bg-muted/40 text-[10px] font-bold uppercase tracking-wider text-muted-foreground"
                                                >
                                                    <tr>
                                                        <th class="w-8 p-2 text-center">#</th>
                                                        <th class="p-2">Item Description</th>
                                                        <th class="p-2 text-center">Unit</th>
                                                        <th class="p-2 text-center">Qty</th>
                                                        <th class="p-2 text-right">Unit Cost</th>
                                                        <th class="p-2 text-right">Line Total</th>
                                                        <th class="p-2 text-center">Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-border">
                                                    <tr
                                                        v-for="item in invoiceLineItems"
                                                        :key="item.index"
                                                        class="transition-colors hover:bg-muted/20"
                                                    >
                                                        <td class="p-2 text-center font-mono text-muted-foreground">{{ item.index }}</td>
                                                        <td class="p-2">
                                                            <div class="font-semibold text-foreground">{{ item.name }}</div>
                                                            <div v-if="item.sku" class="font-mono text-[10px] text-muted-foreground">
                                                                SKU: {{ item.sku }}
                                                            </div>
                                                        </td>
                                                        <td class="p-2 text-center text-muted-foreground">{{ item.packageUnit }}</td>
                                                        <td class="p-2 text-center font-mono font-bold text-foreground">{{ item.quantity }}</td>
                                                        <td class="p-2 text-right font-mono text-muted-foreground">
                                                            {{ formatCurrency(item.unitPrice) }}
                                                        </td>
                                                        <td class="p-2 text-right font-mono font-bold text-foreground">
                                                            {{ formatCurrency(item.lineTotal) }}
                                                        </td>
                                                        <td class="p-2 text-center">
                                                            <span
                                                                class="inline-flex items-center gap-0.5 rounded bg-emerald-500/10 px-1.5 py-0.5 text-[9px] font-bold text-emerald-700 dark:text-emerald-400"
                                                            >
                                                                <Check class="size-2.5" /> Exact
                                                            </span>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- 3. Financial Summary & Reconciliation Audit -->
                                    <div class="rounded-xl border border-border bg-card p-4">
                                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                            <div class="rounded-lg border border-border bg-muted/20 p-2.5 text-center">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">Subtotal</span>
                                                <span class="mt-0.5 block font-mono text-xs font-bold text-foreground">{{
                                                    formatCurrency(previewInvoice.subtotal)
                                                }}</span>
                                            </div>
                                            <div class="rounded-lg border border-border bg-muted/20 p-2.5 text-center">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">16% VAT</span>
                                                <span class="mt-0.5 block font-mono text-xs font-bold text-foreground">{{
                                                    formatCurrency(previewInvoice.taxAmount)
                                                }}</span>
                                            </div>
                                            <div class="rounded-lg border border-emerald-500/20 bg-emerald-500/10 p-2.5 text-center">
                                                <span class="block text-[10px] font-bold uppercase text-emerald-700 dark:text-emerald-400"
                                                    >Total Invoiced</span
                                                >
                                                <span class="mt-0.5 block font-mono text-sm font-black text-emerald-800 dark:text-emerald-300">{{
                                                    formatCurrency(previewInvoice.totalAmount)
                                                }}</span>
                                            </div>
                                            <div class="rounded-lg border border-border bg-muted/20 p-2.5 text-center">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">PO Variance</span>
                                                <span
                                                    :class="[
                                                        'mt-0.5 block font-mono text-xs font-black',
                                                        previewInvoice.varianceAmount === 0
                                                            ? 'text-emerald-600 dark:text-emerald-400'
                                                            : 'text-amber-600 dark:text-amber-400',
                                                    ]"
                                                >
                                                    {{
                                                        previewInvoice.varianceAmount === 0
                                                            ? 'Zero (Matched)'
                                                            : formatCurrency(Math.abs(previewInvoice.varianceAmount))
                                                    }}
                                                </span>
                                            </div>
                                        </div>

                                        <div
                                            class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3 text-xs text-muted-foreground"
                                        >
                                            <div class="flex items-center gap-1.5">
                                                <ShieldCheck class="size-4 text-emerald-500" />
                                                <span
                                                    >Verified by <strong class="text-foreground">{{ previewInvoice.verifiedByName }}</strong></span
                                                >
                                                <span>on {{ previewInvoice.verifiedAt || '—' }}</span>
                                            </div>
                                            <div v-if="previewInvoice.notes" class="italic">Note: {{ previewInvoice.notes }}</div>
                                        </div>
                                    </div>

                                    <!-- 4. eTIMS Verification & Transmission Actions -->
                                    <div class="shadow-xs space-y-3 rounded-xl border border-primary/30 bg-primary/5 p-4">
                                        <div class="flex items-center justify-between">
                                            <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-foreground">
                                                <ShieldCheck class="size-3.5 text-primary" />
                                                <span>eTIMS Fiscal Status &amp; Gateway</span>
                                            </div>
                                            <Badge
                                                :variant="previewInvoice.verificationStatus === 'VALID' ? 'success' : 'outline'"
                                                class="flex items-center gap-1 text-[10px] font-bold"
                                            >
                                                <CheckCircle2 v-if="previewInvoice.verificationStatus === 'VALID'" class="size-3" />
                                                <span>{{
                                                    previewInvoice.verificationStatus === 'VALID'
                                                        ? 'eTIMS Verified'
                                                        : previewInvoice.verificationStatus === 'MANUALLY_ENTERED'
                                                          ? 'Manual Fiscal Import'
                                                          : previewInvoice.verificationStatus || 'Unverified'
                                                }}</span>
                                            </Badge>
                                        </div>

                                        <div class="grid grid-cols-2 gap-2 text-xs">
                                            <div class="rounded-lg border border-border bg-background p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">CU Invoice #</span>
                                                <span
                                                    class="mt-0.5 block truncate font-mono font-bold text-foreground"
                                                    :title="previewInvoice.cuInvoiceNumber || previewInvoice.invoiceNumber"
                                                    >{{ previewInvoice.cuInvoiceNumber || previewInvoice.invoiceNumber }}</span
                                                >
                                            </div>
                                            <div class="rounded-lg border border-border bg-background p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">CU Serial #</span>
                                                <span
                                                    class="mt-0.5 block truncate font-mono font-bold text-foreground"
                                                    :title="previewInvoice.cuSerialNumber || previewInvoice.controlUnitCode || 'N/A'"
                                                    >{{ previewInvoice.cuSerialNumber || previewInvoice.controlUnitCode || 'N/A' }}</span
                                                >
                                            </div>
                                            <div class="rounded-lg border border-border bg-background p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">Lookup Gateway</span>
                                                <span
                                                    class="mt-0.5 block truncate text-foreground"
                                                    :title="previewInvoice.lookupProvider || 'Local Fiscal Archive'"
                                                    >{{ previewInvoice.lookupProvider || 'Local Fiscal Archive' }}</span
                                                >
                                            </div>
                                            <div class="rounded-lg border border-border bg-background p-2.5">
                                                <span class="block text-[10px] font-bold uppercase text-muted-foreground">Verification Time</span>
                                                <span class="mt-0.5 block truncate font-mono text-muted-foreground">{{
                                                    previewInvoice.retrievalTimestamp || previewInvoice.verifiedAt || '—'
                                                }}</span>
                                            </div>
                                        </div>

                                        <div class="flex flex-col justify-between gap-3 border-t border-primary/20 pt-2 sm:flex-row sm:items-center">
                                            <div class="text-[11px] text-muted-foreground">
                                                Query or transmit fiscal parameters to authorized KRA eTIMS endpoint.
                                            </div>
                                            <Button
                                                type="button"
                                                size="sm"
                                                class="shadow-xs h-8 shrink-0 gap-1.5 bg-primary text-xs font-bold text-primary-foreground hover:bg-primary/90"
                                                :disabled="isVerifyingEtims"
                                                @click="verifyCurrentInvoiceWithEtims"
                                            >
                                                <Send v-if="!isVerifyingEtims" class="size-3.5" />
                                                <Loader2 v-else class="size-3.5 animate-spin" />
                                                <span>{{ isVerifyingEtims ? 'Querying eTIMS...' : 'Send / Verify with eTIMS' }}</span>
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="flex shrink-0 items-center justify-between border-t border-border bg-muted/30 px-6 py-3.5">
                    <Button variant="ghost" size="sm" class="text-xs" @click="previewModalOpen = false">Close</Button>
                    <div class="flex items-center gap-2">
                        <Button size="sm" variant="outline" class="h-8 gap-1.5 text-xs font-semibold" @click="printInvoiceDocument">
                            <Printer class="size-3.5 text-primary" />
                            Print Document
                        </Button>
                        <a
                            v-if="previewInvoice?.hasDocument"
                            :href="`/inventory/invoices/${previewInvoice?.id}/document`"
                            :download="previewInvoice?.fileName || 'invoice'"
                            class="shadow-xs inline-flex h-8 items-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-semibold text-primary-foreground hover:bg-primary/90"
                        >
                            <Download class="size-3.5" />
                            Download Attachment
                        </a>
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Bulk Paste Items Dialog -->
        <Dialog :open="bulkPasteModalOpen" @update:open="(v) => (bulkPasteModalOpen = v)">
            <DialogContent class="w-[calc(100vw-1.25rem)] max-w-sm border-border bg-card p-3.5 shadow-2xl sm:max-w-lg sm:p-6">
                <DialogHeader class="space-y-1.5 border-b border-border pb-2.5 sm:pb-3">
                    <DialogTitle class="flex items-center gap-2 text-base font-bold text-foreground">
                        <FileSpreadsheet class="size-5 text-primary" />
                        <span>Bulk Paste Items from Excel or CSV</span>
                    </DialogTitle>
                    <p class="text-xs text-muted-foreground">Paste up to 100 rows copied straight from your spreadsheet or supplier invoice.</p>
                </DialogHeader>

                <div class="space-y-3 py-3 text-xs">
                    <div class="space-y-1 rounded-lg border border-border bg-muted/30 p-2.5 text-[11px] text-muted-foreground">
                        <p class="font-semibold text-foreground">Accepted Formats (Tab or Comma Delimited):</p>
                        <p class="rounded border border-border bg-background p-1.5 font-mono">
                            Item Name [tab/comma] Quantity [tab/comma] Unit Price [tab/comma] VAT%
                        </p>
                        <p class="text-[10px] italic">Example: Basmati Rice 25kg [tab] 2 [tab] 3200 [tab] 16</p>
                    </div>

                    <textarea
                        v-model="bulkPasteText"
                        rows="8"
                        class="w-full rounded-lg border border-border bg-background p-3 font-mono text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-primary"
                        placeholder="Sugar 50kg&#9;2&#9;66000&#9;16&#10;Basmati Rice 25kg&#9;5&#9;3200&#9;16&#10;Cooking Oil 20L&#9;1&#9;6100&#9;16"
                    ></textarea>
                </div>

                <DialogFooter class="flex border-t border-border pt-3 sm:justify-between">
                    <Button variant="ghost" size="sm" @click="bulkPasteModalOpen = false">Cancel</Button>
                    <Button size="sm" class="gap-1.5 font-bold" @click="processBulkPaste">
                        <Zap class="size-3.5" />
                        <span>Parse &amp; Insert Lines</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Delete Confirmation Dialog -->
        <ConfirmDialog
            v-model:open="deleteConfirmOpen"
            title="Delete Stored Invoice"
            description="Are you sure you want to permanently delete this stored invoice and remove its softcopy document from disk?"
            :item-name="invoiceToDelete ? `${invoiceToDelete.invoiceNumber} (${invoiceToDelete.supplier?.name || 'Vendor'})` : undefined"
            confirm-text="Yes, Delete Invoice"
            @confirm="confirmDeleteInvoice"
        />
    </AppLayout>
</template>

<style>
@media print {
    body * {
        visibility: hidden !important;
    }
    #printable-invoice-sheet,
    #printable-invoice-sheet * {
        visibility: visible !important;
    }
    #printable-invoice-sheet {
        position: fixed !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        height: auto !important;
        margin: 0 !important;
        padding: 10mm !important;
        background: #ffffff !important;
        color: #000000 !important;
        box-shadow: none !important;
        border: none !important;
        z-index: 9999999 !important;
    }
}
</style>
