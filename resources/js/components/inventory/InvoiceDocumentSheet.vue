<script setup lang="ts">
import { formatCurrency } from '@/composables/useCurrency';

export interface InvoiceLineItem {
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

const props = withDefaults(
    defineProps<{
        invoice: any;
        lineItems: InvoiceLineItem[];
        tenant?: any;
        compact?: boolean;
        showSignatures?: boolean;
    }>(),
    {
        tenant: null,
        compact: false,
        showSignatures: true,
    },
);
</script>

<template>
    <div
        class="w-full rounded-xl border border-neutral-300 bg-white text-neutral-900 shadow-sm"
        :class="compact ? 'p-4 text-xs sm:p-5' : 'mx-auto max-w-4xl p-6 text-xs shadow-md sm:p-8'"
        style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    >
        <!-- Top Branding & Document Meta -->
        <div class="flex flex-col justify-between gap-4 border-b-2 border-emerald-800 sm:flex-row sm:items-start" :class="compact ? 'pb-3' : 'pb-5'">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex size-6 items-center justify-center rounded-md bg-emerald-800 text-[11px] font-black text-white"
                        >POS</span
                    >
                    <h2 class="font-black uppercase tracking-wider text-emerald-900" :class="compact ? 'text-base sm:text-lg' : 'text-xl'">
                        {{ tenant?.name || 'MDE RETAIL SYSTEMS' }}
                    </h2>
                </div>
                <p class="mt-1 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                    OFFICIAL SUPPLIER TAX INVOICE &amp; PROCUREMENT RECORD
                </p>
                <p class="text-[11px] text-neutral-600">Receiving Branch: <span class="font-semibold text-neutral-800">Main Retail Store</span></p>
                <p v-if="invoice?.taxPin || invoice?.supplier?.taxPin" class="font-mono text-[11px] text-neutral-600">
                    Tax PIN: <span class="font-bold text-neutral-900">{{ invoice.taxPin || invoice.supplier?.taxPin }}</span>
                </p>
            </div>

            <div class="sm:text-right">
                <div
                    class="inline-block rounded-md border border-neutral-200 bg-neutral-100 px-2.5 py-0.5 font-mono text-[11px] font-black uppercase tracking-wide text-neutral-800"
                >
                    TAX INVOICE
                </div>
                <div class="mt-1 font-mono font-black text-neutral-900" :class="compact ? 'text-lg' : 'text-xl'">
                    {{ invoice?.invoiceNumber || 'INV-DRAFT' }}
                </div>
                <div class="mt-0.5 text-xs text-neutral-600">
                    Invoice Date: <span class="font-mono font-bold text-neutral-900">{{ invoice?.invoiceDate || 'N/A' }}</span>
                </div>
                <div v-if="invoice?.controlUnitCode" class="mt-0.5 font-mono text-[11px] text-neutral-600">
                    CU / Fiscal Code: <span class="font-bold text-neutral-900">{{ invoice.controlUnitCode }}</span>
                </div>
                <div class="mt-1.5 flex flex-wrap gap-1 sm:justify-end">
                    <span
                        :class="[
                            'inline-flex items-center rounded-md px-2 py-0.5 text-[9px] font-black uppercase tracking-wide',
                            invoice?.reconciliationStatus === 'MATCHED'
                                ? 'border border-emerald-300 bg-emerald-100 text-emerald-800'
                                : 'border border-amber-300 bg-amber-100 text-amber-800',
                        ]"
                    >
                        {{ invoice?.reconciliationStatus === 'MATCHED' ? 'MATCHED WITH PO' : invoice?.status || 'ARCHIVED' }}
                    </span>
                    <span
                        class="inline-flex items-center rounded-md border border-neutral-300 bg-neutral-100 px-2 py-0.5 text-[9px] font-bold text-neutral-700"
                    >
                        AUDITED RECORD
                    </span>
                </div>
            </div>
        </div>

        <!-- Parties Information (Supplier vs Billed-to) -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2" :class="compact ? 'mt-3' : 'mt-5 gap-4'">
            <!-- Supplier Box -->
            <div class="rounded-lg border border-neutral-200 bg-neutral-50/80 p-3 text-xs">
                <div class="text-[9px] font-black uppercase tracking-wider text-neutral-500">SUPPLIER / ISSUING VENDOR</div>
                <div class="mt-0.5 truncate text-xs font-black text-neutral-900">
                    {{ invoice?.supplier?.name || invoice?.sellerName || 'Local / Cash Merchant' }}
                </div>
                <div class="mt-1.5 space-y-0.5 text-[11px] text-neutral-600">
                    <div v-if="invoice?.supplier?.taxPin || invoice?.taxPin || invoice?.sellerPin" class="flex justify-between">
                        <span>Tax PIN:</span>
                        <span class="font-mono font-bold text-neutral-900">{{
                            invoice.supplier?.taxPin || invoice.taxPin || invoice.sellerPin
                        }}</span>
                    </div>
                    <div v-if="invoice?.supplier?.phone" class="flex justify-between">
                        <span>Phone:</span>
                        <span class="font-medium text-neutral-800">{{ invoice.supplier.phone }}</span>
                    </div>
                    <div v-if="invoice?.supplier?.email" class="flex justify-between">
                        <span>Email:</span>
                        <span class="truncate font-medium text-neutral-800">{{ invoice.supplier.email }}</span>
                    </div>
                    <div v-if="invoice?.supplier?.address" class="flex justify-between">
                        <span>Address:</span>
                        <span class="truncate font-medium text-neutral-800">{{ invoice.supplier.address }}</span>
                    </div>
                    <div v-if="invoice?.importSource" class="mt-1 flex justify-between border-t border-neutral-200 pt-1">
                        <span>Import Origin:</span>
                        <span class="font-semibold text-neutral-800">
                            {{
                                invoice.importSource === 'AUTOMATIC_LOOKUP'
                                    ? 'KRA eTIMS Retrieval'
                                    : invoice.importSource === 'MANUAL_ENTRY'
                                      ? 'Manual Fiscal Entry'
                                      : 'Document Scan'
                            }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Billed / Linked Order Box -->
            <div class="rounded-lg border border-neutral-200 bg-neutral-50/80 p-3 text-xs">
                <div class="text-[9px] font-black uppercase tracking-wider text-neutral-500">BILLED &amp; DELIVERED TO</div>
                <div class="mt-0.5 truncate text-xs font-black text-neutral-900">
                    {{ invoice?.buyerName || tenant?.name || 'MDE Retail Operations' }}
                </div>
                <div class="mt-1.5 space-y-0.5 text-[11px] text-neutral-600">
                    <div v-if="invoice?.buyerPin" class="flex justify-between">
                        <span>Buyer PIN:</span>
                        <span class="font-mono font-bold text-neutral-900">{{ invoice.buyerPin }}</span>
                    </div>
                    <div v-if="invoice?.purchase" class="flex justify-between">
                        <span>Linked PO Ref:</span>
                        <span class="font-mono font-bold text-sky-800">{{ invoice.purchase.refNumber }} ({{ invoice.purchase.documentType }})</span>
                    </div>
                    <div v-else class="flex justify-between">
                        <span>Record Type:</span>
                        <span class="font-medium text-neutral-800">Direct Fiscal Archive</span>
                    </div>
                    <div v-if="invoice?.purchase?.orderDate" class="flex justify-between">
                        <span>Order Date:</span>
                        <span class="font-mono text-neutral-800">{{ invoice.purchase.orderDate }}</span>
                    </div>
                    <div v-if="invoice?.purchase?.lpoPurpose" class="flex justify-between">
                        <span>Purpose:</span>
                        <span class="truncate font-medium text-neutral-800">{{ invoice.purchase.lpoPurpose }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Verified By:</span>
                        <span class="font-bold text-neutral-900">{{ invoice?.verifiedByName || 'Procurement Officer' }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabular Line Items -->
        <div :class="compact ? 'mt-4' : 'mt-6'">
            <div class="mb-1.5 flex items-center justify-between">
                <h3 class="text-[10px] font-black uppercase tracking-wider text-neutral-900">Itemized Goods &amp; Procurement Line Items</h3>
                <span class="font-mono text-[10px] font-bold text-neutral-500">
                    {{ lineItems.length }} {{ lineItems.length === 1 ? 'Line Item' : 'Line Items' }}
                </span>
            </div>

            <!-- Mobile compact cards (hidden on sm+) -->
            <div class="space-y-2 sm:hidden">
                <div v-for="item in lineItems" :key="item.index" class="rounded-lg border border-neutral-200 bg-neutral-50/80 p-2.5">
                    <div class="flex items-start justify-between gap-1.5">
                        <div class="min-w-0 flex-1">
                            <div class="text-[11px] font-bold leading-tight text-neutral-900">{{ item.name }}</div>
                            <div v-if="item.sku" class="font-mono text-[9px] text-neutral-500">SKU: {{ item.sku }}</div>
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="font-mono text-[11px] font-bold text-neutral-900">{{ formatCurrency(item.lineTotal) }}</div>
                            <div class="text-[9px] text-neutral-500">Total</div>
                        </div>
                    </div>
                    <div class="mt-1.5 grid grid-cols-3 gap-1 text-[10px]">
                        <div class="rounded bg-neutral-100 px-1.5 py-1 text-center">
                            <div class="text-[9px] text-neutral-500">Unit</div>
                            <div class="font-medium text-neutral-800">{{ item.packageUnit }}</div>
                        </div>
                        <div class="rounded bg-neutral-100 px-1.5 py-1 text-center">
                            <div class="text-[9px] text-neutral-500">Qty</div>
                            <div class="font-mono font-bold text-neutral-900">{{ item.quantity.toLocaleString() }}</div>
                        </div>
                        <div class="rounded bg-neutral-100 px-1.5 py-1 text-center">
                            <div class="text-[9px] text-neutral-500">Unit Price</div>
                            <div class="font-mono text-neutral-800">{{ formatCurrency(item.unitPrice) }}</div>
                        </div>
                    </div>
                    <div v-if="item.taxAmount > 0" class="mt-1 text-right font-mono text-[10px] text-neutral-500">
                        VAT: {{ formatCurrency(item.taxAmount) }}
                    </div>
                </div>
            </div>

            <!-- Desktop table (hidden on mobile) -->
            <div class="hidden overflow-x-auto sm:block">
                <table class="w-full border-collapse border border-neutral-300 text-left text-[11px]">
                    <thead>
                        <tr class="bg-neutral-100 text-[9px] font-bold uppercase tracking-wider text-neutral-700">
                            <th class="w-8 border border-neutral-300 p-2 text-center">#</th>
                            <th class="border border-neutral-300 p-2">Item Description &amp; Details</th>
                            <th class="border border-neutral-300 p-2 text-center">Unit</th>
                            <th class="border border-neutral-300 p-2 text-center">Qty</th>
                            <th class="border border-neutral-300 p-2 text-right">Unit Price</th>
                            <th class="border border-neutral-300 p-2 text-right">VAT (16%)</th>
                            <th class="border border-neutral-300 p-2 text-right">Line Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in lineItems" :key="item.index" class="transition-colors hover:bg-neutral-50/60">
                            <td class="border border-neutral-300 p-2 text-center font-mono font-bold text-neutral-500">
                                {{ item.index }}
                            </td>
                            <td class="border border-neutral-300 p-2">
                                <div class="font-bold text-neutral-900">{{ item.name }}</div>
                                <div v-if="item.sku" class="font-mono text-[9px] text-neutral-500">SKU: {{ item.sku }}</div>
                            </td>
                            <td class="whitespace-nowrap border border-neutral-300 p-2 text-center font-medium text-neutral-700">
                                {{ item.packageUnit }}
                                <span v-if="item.packs" class="block text-[9px] text-neutral-500">({{ item.packs }} pk)</span>
                            </td>
                            <td class="border border-neutral-300 p-2 text-center font-mono font-bold text-neutral-900">
                                {{ item.quantity.toLocaleString() }}
                            </td>
                            <td class="whitespace-nowrap border border-neutral-300 p-2 text-right font-mono text-neutral-800">
                                {{ formatCurrency(item.unitPrice) }}
                            </td>
                            <td class="whitespace-nowrap border border-neutral-300 p-2 text-right font-mono text-neutral-600">
                                {{ item.taxAmount > 0 ? formatCurrency(item.taxAmount) : '0.00' }}
                            </td>
                            <td class="whitespace-nowrap border border-neutral-300 p-2 text-right font-mono font-bold text-neutral-900">
                                {{ formatCurrency(item.lineTotal) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Financial Totals & Reconciliation Audit -->
        <div class="mt-4 flex flex-col justify-between gap-4 sm:flex-row">
            <!-- Left: Reconciliation Notes -->
            <div class="flex-1 space-y-1.5 text-xs">
                <div class="rounded-lg border border-neutral-200 bg-neutral-50 p-2.5">
                    <div class="text-[9px] font-black uppercase tracking-wider text-neutral-500">Reconciliation &amp; Payment Audit</div>
                    <div class="mt-1 space-y-1 text-[11px] text-neutral-700">
                        <div class="flex justify-between">
                            <span>Reconciliation Match:</span>
                            <span class="font-bold" :class="invoice?.reconciliationStatus === 'MATCHED' ? 'text-emerald-700' : 'text-neutral-800'">
                                {{
                                    invoice?.reconciliationStatus === 'MATCHED'
                                        ? 'PO &amp; Invoice Match'
                                        : invoice?.reconciliationStatus || 'Audited'
                                }}
                            </span>
                        </div>
                        <div v-if="invoice?.purchase" class="flex justify-between">
                            <span>PO Expected Amount:</span>
                            <span class="font-mono font-semibold">{{ formatCurrency(invoice.poExpectedTotal || invoice.purchase.amount) }}</span>
                        </div>
                        <div v-if="invoice?.purchase" class="flex justify-between">
                            <span>Reconciliation Variance:</span>
                            <span class="font-mono font-bold" :class="invoice.varianceAmount === 0 ? 'text-emerald-700' : 'text-amber-700'">
                                {{ invoice.varianceAmount === 0 ? 'KES 0.00 (Zero Variance)' : formatCurrency(Math.abs(invoice.varianceAmount)) }}
                            </span>
                        </div>
                        <div v-if="invoice?.notes" class="mt-1 border-t border-neutral-200 pt-1 text-[10px] italic text-neutral-600">
                            Note: {{ invoice.notes }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Financial Summary — Mobile stacked / Desktop table -->
            <div class="w-full sm:w-72">
                <!-- Mobile stacked totals (hidden on sm+) -->
                <div class="space-y-1.5 rounded-lg border border-neutral-200 bg-neutral-50 p-2.5 text-[11px] sm:hidden">
                    <div class="flex justify-between">
                        <span class="font-bold text-neutral-600">Subtotal (Excl. Tax):</span>
                        <span class="font-mono font-bold text-neutral-900">{{ formatCurrency(invoice?.subtotal || 0) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-bold text-neutral-600">VAT (16%):</span>
                        <span class="font-mono text-neutral-800">{{ formatCurrency(invoice?.taxAmount || 0) }}</span>
                    </div>
                    <div class="flex justify-between border-t-2 border-emerald-800 pt-1.5">
                        <span class="text-[10px] font-black uppercase text-emerald-900">Total Invoiced:</span>
                        <span class="font-mono text-sm font-black text-emerald-900">{{ formatCurrency(invoice?.totalAmount || 0) }}</span>
                    </div>
                </div>
                <!-- Desktop table (hidden on mobile) -->
                <table class="hidden w-full border-collapse border border-neutral-300 text-[11px] sm:table">
                    <tbody>
                        <tr>
                            <td class="border border-neutral-300 bg-neutral-50 p-2 font-bold text-neutral-600">Subtotal (Excl. Tax):</td>
                            <td class="border border-neutral-300 p-2 text-right font-mono font-bold text-neutral-900">
                                {{ formatCurrency(invoice?.subtotal || 0) }}
                            </td>
                        </tr>
                        <tr>
                            <td class="border border-neutral-300 bg-neutral-50 p-2 font-bold text-neutral-600">Value Added Tax (16% VAT):</td>
                            <td class="border border-neutral-300 p-2 text-right font-mono text-neutral-800">
                                {{ formatCurrency(invoice?.taxAmount || 0) }}
                            </td>
                        </tr>
                        <tr class="border-t-2 border-emerald-800 bg-emerald-50">
                            <td class="border border-neutral-300 p-2 text-[10px] font-black uppercase text-emerald-900">Total Invoiced:</td>
                            <td class="border border-neutral-300 p-2 text-right font-mono text-sm font-black text-emerald-900">
                                {{ formatCurrency(invoice?.totalAmount || 0) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Signatures / Stamps -->
        <div v-if="showSignatures" :class="compact ? 'mt-5 border-t border-neutral-300 pt-4' : 'mt-8 border-t border-neutral-300 pt-6'">
            <div class="grid grid-cols-2 gap-4 text-center text-xs">
                <div>
                    <div class="mx-auto h-8 w-36 border-b border-dashed border-neutral-400"></div>
                    <div class="mt-1 text-[11px] font-bold text-neutral-900">Store Receiving Officer</div>
                    <div class="text-[9px] text-neutral-500">Sign, Stamp &amp; Date</div>
                </div>
                <div>
                    <div class="mx-auto h-8 w-36 border-b border-dashed border-neutral-400"></div>
                    <div class="mt-1 text-[11px] font-bold text-neutral-900">Authorized: {{ invoice?.verifiedByName || 'Procurement Manager' }}</div>
                    <div class="text-[9px] text-neutral-500">Official Fiscal Verification Stamp</div>
                </div>
            </div>
        </div>
    </div>
</template>
