<script setup lang="ts">
import CameraScannerModal from '@/components/pos/CameraScannerModal.vue';
import HoldSalesDrawer from '@/components/pos/HoldSalesDrawer.vue';
import InlineCameraScanner from '@/components/pos/InlineCameraScanner.vue';
import PaymentModal from '@/components/pos/PaymentModal.vue';
import PosGuideOverlay from '@/components/pos/PosGuideOverlay.vue';
import ReceiptModal from '@/components/pos/ReceiptModal.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useBarcodeScanner } from '@/composables/useBarcodeScanner';
import { useBranch } from '@/composables/useBranch';
import { useBusinessTerms } from '@/composables/useBusinessTerms';
import type { Customer, PaymentEntry, ProductItem } from '@/composables/useCart';
import { useCart } from '@/composables/useCart';
import { formatCurrency } from '@/composables/useCurrency';
import { useFeatures } from '@/composables/useFeatures';
import { isInputFocused } from '@/composables/useKeyboardNavigation';
import { usePermissions } from '@/composables/usePermissions';
import { useTenant } from '@/composables/useTenant';
import { useToast } from '@/composables/useToast';
import PosLayout from '@/layouts/PosLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    ArrowRight,
    Banknote,
    CreditCard,
    ExternalLink,
    Globe,
    LayoutGrid,
    Minus,
    Package,
    PauseCircle,
    Pill,
    Play,
    Plus,
    ScanBarcode,
    Search,
    ShoppingCart,
    Smartphone,
    Trash2,
    Truck,
    UserCheck,
    Utensils,
    X,
    Zap,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{
    products?: any[];
    branches?: any[];
    customers?: any[];
}>();

const page = usePage();
const { currentTenant, isDemo } = useTenant();
const { isMultiBranch, hasModule, hasFeature } = useFeatures();
const { currentRole } = usePermissions();
const authUser = computed(() => page?.props?.auth?.user as any);
const authUserName = computed(() => authUser.value?.name || 'Cashier');
const userRoleName = computed(() => authUser.value?.role || currentRole.value || 'Cashier');
const { currentBranch } = useBranch();
const { terms, activeCatalog } = useBusinessTerms();
const {
    items,
    customer,
    cartDiscountPercent,
    pricingMode,
    heldSales,
    activeReceipt,
    activeRxNumber,
    activeDoctorName,
    activeDeliverySite,
    activeVehicleReg,
    activeTableNumber,
    activeGuestCount,
    itemsCount,
    subtotal,
    discountAmount,
    taxAmount,
    total,
    addItem,
    updateQuantity,
    updateItemDiscount,
    updateItemPrice,
    removeItem,
    clearCart,
    setPricingMode,
    setCustomer,
    holdSale,
    resumeSale,
    deleteHeldSale,
    completeSale,
    defaultCustomer,
} = useCart();

const { success, error, info } = useToast();

// Supermarket Cashier Operating Mode ('scanner' | 'manual')
const isSupermarket = computed(() => (currentTenant.value?.businessType || 'Supermarket') === 'Supermarket');

// Business Profile details (Name, Slogan, Website)
const businessDisplayName = computed(() => {
    return currentTenant.value?.name?.replace(/^\[DEMO\]\s*/i, '') || 'MDE Retail POS';
});

const businessSlogan = computed(() => {
    const rawSlogan = (currentTenant.value?.slogan || currentTenant.value?.settings?.slogan || '').toString().trim();
    if (rawSlogan && rawSlogan !== '-' && rawSlogan !== '--' && rawSlogan.toLowerCase() !== 'n/a') {
        return rawSlogan;
    }

    const type = currentTenant.value?.businessType || 'Supermarket';
    switch (type) {
        case 'Supermarket':
            return 'Fresh Quality Everyday • Best Prices in Town';
        case 'Wholesale':
            return 'Your Trusted Wholesale & Bulk Distribution Partner';
        case 'Pharmacy':
            return 'Dedicated Care, Genuine Medicine & Wellbeing';
        case 'Hardware':
            return 'Building Trust with Quality Construction Supplies';
        case 'Restaurant':
            return 'Exceptional Taste, Fast Service & Quality Food';
        default:
            return 'Quality Products & Reliable Customer Service';
    }
});

const businessWebsite = computed(() => {
    const raw = (currentTenant.value?.website || currentTenant.value?.settings?.website || '').toString().trim();
    // Ignore empty, dashes, n/a, none, null placeholders
    if (!raw || raw === '-' || raw === '--' || ['n/a', 'na', 'none', 'null', 'undefined'].includes(raw.toLowerCase())) {
        return '';
    }
    // Must look like a real web URL or domain name (at least one dot and 4+ chars)
    const hostPart = raw
        .replace(/^https?:\/\//i, '')
        .replace(/\/.*$/, '')
        .trim();
    if (!hostPart.includes('.') || hostPart.length < 4 || hostPart.endsWith('.')) {
        return '';
    }
    return raw;
});

const businessWebsiteUrl = computed(() => {
    const web = businessWebsite.value?.trim();
    if (!web) return '#';
    return /^https?:\/\//i.test(web) ? web : `https://${web}`;
});

type CashierMode = 'scanner' | 'manual';
const allowedCashierModes = computed<CashierMode[]>(() => {
    const configuredModes = currentTenant.value.settings?.pos_cashier_modes;
    if (!Array.isArray(configuredModes)) return ['scanner', 'manual'];

    const modes = configuredModes.filter((mode): mode is CashierMode => mode === 'scanner' || mode === 'manual');
    return modes.length > 0 ? modes : ['scanner', 'manual'];
});

const getInitialCashierMode = (): CashierMode => {
    if (typeof window !== 'undefined') {
        const saved = localStorage.getItem('mde_pos_sales_mode');
        if ((saved === 'scanner' || saved === 'manual') && allowedCashierModes.value.includes(saved)) {
            return saved;
        }
        const scannerConfig = localStorage.getItem('mde_pos_scanner_enabled');
        if (scannerConfig === 'false' && allowedCashierModes.value.includes('manual')) {
            return 'manual';
        }
    }
    return allowedCashierModes.value.includes('scanner') ? 'scanner' : 'manual';
};

const cashierMode = ref<CashierMode>(getInitialCashierMode());

// Cashier mode lock state (L key to lock, U key to unlock) — persisted in localStorage across sessions
const modeLocked = ref<boolean>(typeof window !== 'undefined' && localStorage.getItem('mde_pos_mode_locked') === 'true');
const lockMode = () => {
    modeLocked.value = true;
    if (typeof window !== 'undefined') {
        localStorage.setItem('mde_pos_mode_locked', 'true');
        localStorage.setItem('mde_pos_sales_mode', cashierMode.value);
    }
};
const unlockMode = () => {
    modeLocked.value = false;
    if (typeof window !== 'undefined') {
        localStorage.removeItem('mde_pos_mode_locked');
    }
};

const setCashierMode = (mode: CashierMode) => {
    if (isSupermarket.value && !allowedCashierModes.value.includes(mode)) {
        info('Mode Disabled', 'This cashier mode is disabled in Store Settings.');
        return;
    }

    if (modeLocked.value) {
        info(
            'Mode Locked',
            `Operating mode is locked in ${cashierMode.value === 'scanner' ? '⚡ Scanner' : '☷ Manual'} Mode. Press "U" key to unlock.`,
        );
        return;
    }
    cashierMode.value = mode;
    if (typeof window !== 'undefined') {
        localStorage.setItem('mde_pos_sales_mode', mode);
    }
    if (mode === 'scanner') {
        nextTick(() => {
            barcodeInput.value?.focus();
        });
    }
};

// Scanner Mode: Cart position toggle (left / right) — persisted in localStorage
type CartSide = 'left' | 'right';
const cartSide = ref<CartSide>((typeof window !== 'undefined' && (localStorage.getItem('mde_pos_cart_side') as CartSide)) || 'right');
const toggleCartSide = () => {
    cartSide.value = cartSide.value === 'right' ? 'left' : 'right';
    if (typeof window !== 'undefined') {
        localStorage.setItem('mde_pos_cart_side', cartSide.value);
    }
};
const setCartSide = (side: CartSide) => {
    cartSide.value = side;
    if (typeof window !== 'undefined') {
        localStorage.setItem('mde_pos_cart_side', side);
    }
};

// Local active product catalog based on backend data with vertical fallback
const selectedCategory = ref('All');
const selectedBrand = ref('All');
const localAddedProducts = ref<ProductItem[]>([]);
const saleBranch = computed(() => {
    const activeBranches = (props.branches ?? []).filter((branch) => branch.status === 'Active');

    return activeBranches.find((branch) => String(branch.id) === String(currentBranch.value.id)) ?? activeBranches[0] ?? null;
});

const productsCatalog = computed<ProductItem[]>(() => {
    const list: ProductItem[] = [];
    if (props.products && props.products.length > 0) {
        props.products.forEach((p) => {
            list.push({
                id: p.id,
                name: p.name,
                sku: p.sku || `SKU-${p.id}`,
                barcode: p.barcode || '',
                category: p.category || 'General',
                brand: p.brand || '',
                costPrice: p.costPrice ?? p.cost_price ?? 0,
                retailPrice: p.sellingPrice ?? p.selling_price ?? p.price ?? 0,
                wholesalePrice: p.wholesalePrice ?? p.wholesale_price ?? p.sellingPrice ?? p.selling_price ?? p.price ?? 0,
                stock: p.stock ?? p.stock_quantity ?? 0,
                branchId: p.branch_id ?? undefined,
                minStock: p.minStock ?? 5,
                unit: p.unit || 'Piece',
                taxRate: p.taxRate ?? 16,
                cartonSku: p.cartonSku,
                baleBarcode: p.baleBarcode,
                productLine: p.productLine,
                genericName: p.genericName,
                specifications: p.specifications,
                dosage: p.dosage,
                batchNumber: p.batchNumber,
                station: p.station,
                serialNumber: p.serialNumber,
                imeiNumber: p.imeiNumber,
                expiryDate: p.expiryDate,
            });
        });
    } else if (activeCatalog.value && activeCatalog.value.length > 0) {
        list.push(...activeCatalog.value);
    }

    if (localAddedProducts.value.length > 0) {
        list.unshift(...localAddedProducts.value);
    }

    const branchFiltered = !saleBranch.value
        ? list.filter((product) => !product.branchId)
        : list.filter((product) => !product.branchId || String(product.branchId) === String(saleBranch.value.id));

    // Check if the user has more than 20 products; if not, supplement from activeCatalog to fill empty spaces
    if (branchFiltered.length < 20 && activeCatalog.value && activeCatalog.value.length > 0) {
        const existingSkus = new Set(branchFiltered.map((p) => (p.sku || '').toUpperCase()));
        const existingNames = new Set(branchFiltered.map((p) => (p.name || '').toLowerCase()));

        for (const item of activeCatalog.value) {
            const itemSku = (item.sku || '').toUpperCase();
            const itemName = (item.name || '').toLowerCase();
            if (!existingSkus.has(itemSku) && !existingNames.has(itemName)) {
                branchFiltered.push({
                    ...item,
                    branchId: saleBranch.value ? saleBranch.value.id : undefined,
                });
                existingSkus.add(itemSku);
                existingNames.add(itemName);
                if (branchFiltered.length >= 24) break;
            }
        }
    }

    return branchFiltered;
});
const activeMobileTab = ref<'catalog' | 'cart'>('catalog');

// Dynamic categories from catalog
const categories = computed(() => {
    const set = new Set<string>();
    set.add('All');
    productsCatalog.value.forEach((p) => {
        if (p.category) set.add(p.category);
    });
    return Array.from(set);
});

// Dynamic brands from catalog
const brands = computed(() => {
    const set = new Set<string>();
    set.add('All');
    productsCatalog.value.forEach((p) => {
        if (p.brand && p.brand.trim()) set.add(p.brand.trim());
    });
    return Array.from(set);
});

// Search & Barcode Scan
const searchQuery = ref('');
const barcodeInput = ref<HTMLInputElement | null>(null);
const notFoundBarcode = ref('');
const showNotFoundBanner = ref(false);
const lastScannedProduct = ref<ProductItem | null>(null);
const lastScanTime = ref<string>('');

// Quick Add Product Modal state
const quickAddModalOpen = ref(false);
const quickAddName = ref('');
const quickAddBarcode = ref('');
const quickAddCategory = ref('General');
const quickAddPrice = ref<number | ''>('');
const quickAddCost = ref<number | ''>('');
const quickAddStock = ref<number>(20);

// Customer Accounts
const demoCustomers: Customer[] = [
    {
        id: 'cust-1',
        name: 'Ochieng Retailers (Wholesale)',
        phone: '+254 711 223 344',
        email: 'ochieng@retails.co.ke',
        group: 'Wholesale',
        creditLimit: 500000,
        currentBalance: 124000,
        status: 'Active',
    },
    {
        id: 'cust-2',
        name: 'Grace Muthoni (VIP / Patient)',
        phone: '+254 722 554 433',
        email: 'grace.m@gmail.com',
        group: 'VIP',
        creditLimit: 50000,
        currentBalance: 8500,
        status: 'Active',
        insuranceProvider: 'Jubilee Health',
        insurancePolicyNo: 'JUB-88912',
    },
    {
        id: 'cust-3',
        name: 'Buildcon Africa Contractors',
        phone: '+254 733 998 877',
        email: 'procurement@buildcon.co.ke',
        group: 'Corporate',
        creditLimit: 1200000,
        currentBalance: 340000,
        status: 'Active',
        siteAddress: 'Westlands Tower, Block 4B',
    },
];

const customersList = ref<Customer[]>([
    defaultCustomer,
    ...(props.customers && props.customers.length > 0 ? props.customers : isDemo.value ? demoCustomers : []),
]);

const newCustomerModalOpen = ref(false);
const newCustName = ref('');
const newCustPhone = ref('');
const newCustGroup = ref<'Retail' | 'Wholesale' | 'VIP' | 'Corporate'>('Retail');
const newCustExtra = ref('');

// Modals State
const paymentModalOpen = ref(false);
const preferredPaymentMethod = ref<'cash' | 'mpesa' | null>(null);
const receiptModalOpen = ref(false);
const autoPrintReceipt = ref(false);
const holdDrawerOpen = ref(false);
const holdNoteModalOpen = ref(false);
const holdNoteText = ref('');
const discountModalOpen = ref(false);
const discountInput = ref(0);
const cameraScannerOpen = ref(false);
const inlineScannerOpen = ref(false);

const openDiscountModal = () => {
    discountModalOpen.value = true;
};

const openNewCustomerModal = () => {
    newCustomerModalOpen.value = true;
};

const openHoldDrawer = () => {
    holdDrawerOpen.value = true;
};

const openCameraScanner = () => {
    cameraScannerOpen.value = true;
};

// Interactive Terminal Guide & Section Walkthrough
const guideOverlayOpen = ref(false);
const guideCurrentStep = ref(0);

const openGuide = (step = 0) => {
    if (!isDemo.value) return;
    guideCurrentStep.value = step;
    guideOverlayOpen.value = true;
};

const handleOpenTour = () => {
    if (guideOverlayOpen.value && guideCurrentStep.value === 0) {
        guideCurrentStep.value = 1;
    } else {
        openGuide(0);
    }
};

const handleMissionFocusSearch = () => {
    activeMobileTab.value = 'catalog';
    nextTick(() => {
        barcodeInput.value?.focus();
        searchQuery.value = '';
    });
};

const handleMissionOpenCustomer = () => {
    activeMobileTab.value = 'cart';
    openNewCustomerModal();
};

const handleMissionOpenPay = () => {
    activeMobileTab.value = 'cart';
    if (items.value.length === 0 && productsCatalog.value.length > 0) {
        addItem(productsCatalog.value[0], 1);
    }
    openPaymentModal();
};

const handleGuideAction = (actionType: string) => {
    switch (actionType) {
        case 'focus-search':
            handleMissionFocusSearch();
            break;
        case 'select-first-category':
            if (categories.value && categories.value.length > 1) {
                selectedCategory.value = categories.value[1];
            } else if (categories.value && categories.value.length > 0) {
                selectedCategory.value = categories.value[0];
            }
            break;
        case 'open-customer':
            handleMissionOpenCustomer();
            break;
        case 'open-checkout':
            handleMissionOpenPay();
            break;
        case 'open-shortcuts':
            info('Keyboard Hotkeys', 'F2 to Search, F12 to Checkout, F4 to Hold Sale, Alt+C for Customer.');
            break;
    }
};

const handleGuideTabSwitch = (tab: 'catalog' | 'cart') => {
    activeMobileTab.value = tab;
};

// Filtered Products
const filteredProducts = computed(() => {
    let result = productsCatalog.value;

    if (selectedCategory.value !== 'All') {
        result = result.filter((p) => p.category === selectedCategory.value);
    }

    if (selectedBrand.value !== 'All') {
        result = result.filter((p) => p.brand === selectedBrand.value);
    }

    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase().trim();
        result = result.filter(
            (p) =>
                p.name.toLowerCase().includes(q) ||
                (p.barcode && p.barcode.toLowerCase().includes(q)) ||
                (p.sku && p.sku.toLowerCase().includes(q)) ||
                (p.category && p.category.toLowerCase().includes(q)) ||
                (p.brand && p.brand.toLowerCase().includes(q)) ||
                (p.unit && p.unit.toLowerCase().includes(q)) ||
                ((p as any).cartonSku && (p as any).cartonSku.toLowerCase().includes(q)) ||
                ((p as any).baleBarcode && (p as any).baleBarcode.toLowerCase().includes(q)) ||
                ((p as any).productLine && (p as any).productLine.toLowerCase().includes(q)) ||
                (p.description && p.description.toLowerCase().includes(q)) ||
                (p.genericName && p.genericName.toLowerCase().includes(q)) ||
                (p.specifications && p.specifications.toLowerCase().includes(q)) ||
                (p.dosage && p.dosage.toLowerCase().includes(q)) ||
                (p.batchNumber && p.batchNumber.toLowerCase().includes(q)) ||
                (p.station && p.station.toLowerCase().includes(q)) ||
                (p.serialNumber && p.serialNumber.toLowerCase().includes(q)) ||
                (p.imeiNumber && p.imeiNumber.includes(q)),
        );
    }

    return result;
});

// Auto-search instant suggestions dropdown (filters by first letter/digit/query and displays prices)
const searchDropdownDismissed = ref(false);
const searchHighlightedIndex = ref(0);

watch(searchQuery, () => {
    searchDropdownDismissed.value = false;
    searchHighlightedIndex.value = 0;
});

const navigateSearchHighlight = (direction: number) => {
    if (autoSearchMatches.value.length === 0) return;
    const total = autoSearchMatches.value.length;
    searchHighlightedIndex.value = (searchHighlightedIndex.value + direction + total) % total;
};

const isSearchDropdownOpen = computed({
    get: () => !searchDropdownDismissed.value && searchQuery.value.trim().length > 0,
    set: (val: boolean) => {
        if (!val) {
            searchDropdownDismissed.value = true;
        }
    },
});

const autoSearchMatches = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return [];

    const matches = productsCatalog.value.filter((p) => {
        const name = (p.name || '').toLowerCase();
        const barcode = (p.barcode || '').toLowerCase();
        const sku = (p.sku || '').toLowerCase();
        const category = (p.category || '').toLowerCase();
        return name.includes(q) || barcode.includes(q) || sku.includes(q) || category.includes(q);
    });

    // Prioritize products starting with the query (first digit or letter), then alphabetical
    return matches
        .sort((a, b) => {
            const aName = (a.name || '').toLowerCase();
            const bName = (b.name || '').toLowerCase();
            const aCode = (a.barcode || a.sku || '').toLowerCase();
            const bCode = (b.barcode || b.sku || '').toLowerCase();

            const aStarts = aName.startsWith(q) || aCode.startsWith(q);
            const bStarts = bName.startsWith(q) || bCode.startsWith(q);

            if (aStarts && !bStarts) return -1;
            if (!aStarts && bStarts) return 1;
            return aName.localeCompare(bName);
        })
        .slice(0, 10);
});

// Single unified product-to-cart handler used across Scanner, Manual, Search, and Quick-Add
let lastAddTimestamp = 0;
let lastAddProductId: string | number | null = null;

const addProductToCart = (product: ProductItem, qty: number = 1): boolean => {
    const now = Date.now();
    // Guard against duplicate event dispatches (e.g. click + select or rapid double-fire < 200ms)
    if (lastAddProductId === product.id && now - lastAddTimestamp < 200) {
        return false;
    }
    lastAddTimestamp = now;
    lastAddProductId = product.id;

    addItem(product, qty);
    return true;
};

const selectAutoSearchResult = (product: ProductItem) => {
    const added = addProductToCart(product, 1);
    if (!added) return;

    searchQuery.value = '';
    searchDropdownDismissed.value = true;
    searchHighlightedIndex.value = 0;
    success('Product Added', `${product.name} added to ticket`);
    nextTick(() => {
        barcodeInput.value?.focus();
    });
};

const getCartQuantity = (productId: string | number) => {
    const item = items.value.find((i) => i.product.id === productId);
    return item ? item.quantity : 0;
};

// Core Barcode / Item Lookup & Add Handler (used by Hardware Scanner, Camera Scanner, and Enter key)
const processScannedBarcode = (rawCode: string) => {
    if (!rawCode) return;
    const cleanCode = rawCode.trim();

    const matched = productsCatalog.value.find(
        (p) =>
            p.barcode === cleanCode ||
            p.sku.toLowerCase() === cleanCode.toLowerCase() ||
            (p as any).cartonSku?.toLowerCase() === cleanCode.toLowerCase() ||
            (p as any).baleBarcode?.toLowerCase() === cleanCode.toLowerCase() ||
            p.serialNumber?.toLowerCase() === cleanCode.toLowerCase() ||
            p.imeiNumber === cleanCode,
    );

    if (matched) {
        const added = addProductToCart(matched, 1);
        if (!added) return;
        lastScannedProduct.value = matched;
        lastScanTime.value = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        searchQuery.value = '';
        notFoundBarcode.value = '';
        showNotFoundBanner.value = false;
        playScanBeep('success');
        success(
            `Scanned: ${matched.name}`,
            `Added 1x ${matched.name} (${formatCurrency(pricingMode.value === 'wholesale' ? matched.wholesalePrice : matched.retailPrice)})`,
        );
        nextTick(() => {
            barcodeInput.value?.focus();
        });
    } else {
        if (filteredProducts.value.length === 1) {
            const fallback = filteredProducts.value[0];
            const added = addProductToCart(fallback, 1);
            if (!added) return;
            lastScannedProduct.value = fallback;
            lastScanTime.value = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            searchQuery.value = '';
            notFoundBarcode.value = '';
            showNotFoundBanner.value = false;
            playScanBeep('success');
            success(`${terms.value.itemLabel} Added`, `${fallback.name} added to cart`);
            nextTick(() => {
                barcodeInput.value?.focus();
            });
        } else if (autoSearchMatches.value.length > 0) {
            const topMatch = autoSearchMatches.value[0];
            const added = addProductToCart(topMatch, 1);
            if (!added) return;
            lastScannedProduct.value = topMatch;
            lastScanTime.value = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            searchQuery.value = '';
            notFoundBarcode.value = '';
            showNotFoundBanner.value = false;
            playScanBeep('success');
            success(`Added: ${topMatch.name}`, `${topMatch.name} added to ticket`);
            nextTick(() => {
                barcodeInput.value?.focus();
            });
        } else {
            playScanBeep('error');
            notFoundBarcode.value = cleanCode;
            showNotFoundBanner.value = true;
            error('Product not found', `No catalog item matches code: ${cleanCode}`);
            nextTick(() => {
                barcodeInput.value?.focus();
                barcodeInput.value?.select?.();
            });
        }
    }
};

// Hardware USB / Bluetooth Barcode Scanner global listener
const {
    isScanning: isHardwareScanning,
    playScanBeep,
    scannerConnected,
} = useBarcodeScanner({
    onScan: (code) => {
        processScannedBarcode(code);
    },
});

// Mobile Camera Barcode Scan Handler
const handleCameraScan = (code: string) => {
    processScannedBarcode(code);
};

// Barcode Scan / Enter handler (Manual Search box & Suggestions)
const handleBarcodeSubmit = () => {
    const raw = searchQuery.value.trim();
    if (!raw) return;

    // 1. If exact barcode or code matches a product in the catalog, add it directly
    const cleanCode = raw;
    const exactMatch = productsCatalog.value.find(
        (p) =>
            p.barcode === cleanCode ||
            p.sku.toLowerCase() === cleanCode.toLowerCase() ||
            (p as any).cartonSku?.toLowerCase() === cleanCode.toLowerCase() ||
            (p as any).baleBarcode?.toLowerCase() === cleanCode.toLowerCase() ||
            p.serialNumber?.toLowerCase() === cleanCode.toLowerCase() ||
            p.imeiNumber === cleanCode,
    );
    if (exactMatch) {
        processScannedBarcode(raw);
        return;
    }

    // 2. If suggestions are open and items exist, select the highlighted/top suggestion
    if (autoSearchMatches.value.length > 0) {
        const item = autoSearchMatches.value[searchHighlightedIndex.value] || autoSearchMatches.value[0];
        selectAutoSearchResult(item);
        return;
    }

    processScannedBarcode(raw);
};

const handleProductClick = (product: ProductItem) => {
    const added = addProductToCart(product, 1);
    if (!added) return;

    success('Added to Cart', `${product.name} (Qty: ${getCartQuantity(product.id)})`);
    if (cashierMode.value === 'scanner') {
        nextTick(() => {
            barcodeInput.value?.focus();
        });
    }
};

const handleSearchNotFound = () => {
    if (isSupermarket.value && allowedCashierModes.value.includes('manual')) {
        setCashierMode('manual');
    }
    searchQuery.value = '';
    showNotFoundBanner.value = false;
    nextTick(() => {
        barcodeInput.value?.focus();
    });
};

const openQuickAddProduct = (barcode = '') => {
    quickAddBarcode.value = barcode;
    quickAddName.value = '';
    quickAddCategory.value = categories.value.find((c) => c !== 'All') || 'General';
    quickAddPrice.value = '';
    quickAddCost.value = '';
    quickAddStock.value = 20;
    quickAddModalOpen.value = true;
};

const handleSaveQuickProduct = () => {
    if (!quickAddName.value.trim()) {
        error('Validation', 'Please enter a product name');
        return;
    }
    const priceNum = Number(quickAddPrice.value) || 0;
    if (priceNum <= 0) {
        error('Validation', 'Please enter a valid selling price');
        return;
    }

    const newProd: ProductItem = {
        id: `local-prod-${Date.now()}`,
        name: quickAddName.value.trim(),
        sku: `SKU-${Date.now().toString().slice(-5)}`,
        barcode: quickAddBarcode.value.trim(),
        category: quickAddCategory.value || 'General',
        brand: '',
        unit: 'Piece',
        costPrice: Number(quickAddCost.value) || 0,
        retailPrice: priceNum,
        wholesalePrice: priceNum,
        stock: Number(quickAddStock.value) || 20,
        minStock: 5,
        taxRate: 16,
    };

    localAddedProducts.value.unshift(newProd);
    quickAddModalOpen.value = false;
    showNotFoundBanner.value = false;

    // Immediately add to active cart
    addProductToCart(newProd, 1);
    lastScannedProduct.value = newProd;
    lastScanTime.value = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    success('Product Registered & Added', `${newProd.name} added to cart at ${formatCurrency(newProd.retailPrice)}`);

    nextTick(() => {
        barcodeInput.value?.focus();
    });
};

// Handle Payment
const openPaymentModal = (method: 'cash' | 'mpesa' | null = null) => {
    if (items.value.length === 0) {
        error('Empty Cart', `Please add ${terms.value.itemsPlural.toLowerCase()} before initiating checkout.`);
        return;
    }
    preferredPaymentMethod.value = method;
    paymentModalOpen.value = true;
};

const handlePaymentComplete = (payload: { payments: PaymentEntry[]; tenderedAmount: number }) => {
    const mpesaPayment = payload.payments.find((payment) => {
        const method = payment.method.toLowerCase().replace(/[^a-z]/g, '');
        return method.includes('mpesa') || method.includes('till') || method.includes('paybill');
    });
    const saleItemsPayload = items.value.map((i) => ({
        product_id: typeof i.product.id === 'number' ? i.product.id : null,
        product_name: i.product.name,
        quantity: i.quantity,
        unit_price: i.unitPrice,
        cost_price: i.product.costPrice ?? 0,
    }));

    const isSplit = payload.payments.length > 1;
    const paymentMethodLabel = isSplit ? `Split (${payload.payments.map((p) => p.method).join(', ')})` : payload.payments[0]?.method || 'Cash';
    const paymentNotes = isSplit
        ? `Split: ${payload.payments.map((p) => `${p.method}: ${formatCurrency(p.amount)}${p.reference ? ' [' + p.reference + ']' : ''}`).join(' • ')}`
        : null;

    router.post(
        '/pos/sale',
        {
            items: saleItemsPayload,
            branch_id: saleBranch.value?.id ?? null,
            subtotal: subtotal.value,
            tax_amount: taxAmount.value,
            discount_amount: discountAmount.value,
            total: total.value,
            payment_method: paymentMethodLabel,
            mpesa_code: mpesaPayment?.reference || null,
            mpesa_payer_name: mpesaPayment?.payerName || null,
            mpesa_intent_id: !isSplit ? mpesaPayment?.intentId || null : null,
            mpesa_payment_method_code: mpesaPayment?.paymentMethodCode || null,
            customer_name: customer.value.name !== 'Walk-in Customer' ? customer.value.name : null,
            customer_phone: customer.value.phone || null,
            notes: paymentNotes,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                const cashierDisplayName = authUserName.value || 'Cashier';
                const cashierAvatarUrl = authUser.value?.avatar || null;

                const sale = completeSale(
                    currentTenant.value.name,
                    saleBranch.value?.name ?? currentBranch.value.name,
                    cashierDisplayName,
                    payload.payments,
                    payload.tenderedAmount,
                    {
                        rxNumber: activeRxNumber.value,
                        doctorName: activeDoctorName.value,
                        deliverySite: activeDeliverySite.value,
                        vehicleReg: activeVehicleReg.value,
                        tableNumber: activeTableNumber.value,
                        guestCount: activeGuestCount.value,
                        serverName: cashierDisplayName,
                        cashierAvatar: cashierAvatarUrl,
                    },
                );

                autoPrintReceipt.value = Boolean(mpesaPayment);
                paymentModalOpen.value = false;
                receiptModalOpen.value = true;
                success('Transaction Completed!', `${terms.value.receiptTitle} ${sale.receiptNumber} generated.`);
            },
            onError: (errs) => {
                const message = Object.values(errs)[0] ?? 'The sale could not be saved. Verify the payment and try again.';
                error('Sale Failed', message);
                paymentModalOpen.value = false;
            },
        },
    );
};

// Hold Sale workflow
const triggerHoldSale = () => {
    if (items.value.length === 0) {
        error('Empty Cart', `Cannot hold an empty order.`);
        return;
    }
    holdNoteText.value = '';
    holdNoteModalOpen.value = true;
};

const confirmHoldSale = () => {
    const held = holdSale(holdNoteText.value);
    holdNoteModalOpen.value = false;
    if (held) {
        info('Order Saved', `Draft ${held.id} saved under ${terms.value.heldDrawerTitle}.`);
    }
};

const handleResumeHeld = (id: string) => {
    resumeSale(id);
    holdDrawerOpen.value = false;
    success('Order Resumed', `Loaded order ${id} into active terminal.`);
};

const handleDeleteHeld = (id: string) => {
    deleteHeldSale(id);
    info('Cart Discarded', `Held cart ${id} has been removed.`);
};

// Create New Quick Customer
const handleCreateCustomer = () => {
    if (!newCustName.value.trim() || !newCustPhone.value.trim()) {
        error('Validation', `Please provide ${terms.value.clientLabel.toLowerCase()} name and phone number.`);
        return;
    }

    const newCust: Customer = {
        id: `cust-${Date.now()}`,
        name: newCustName.value.trim(),
        phone: newCustPhone.value.trim(),
        email: `${newCustName.value.toLowerCase().replace(/\s+/g, '')}@client.local`,
        group: newCustGroup.value,
        creditLimit: newCustGroup.value === 'Wholesale' ? 200000 : 20000,
        currentBalance: 0,
        status: 'Active',
        siteAddress: terms.value.showDimensionsAndSite ? newCustExtra.value : undefined,
        insurancePolicyNo: terms.value.showPrescriptions ? newCustExtra.value : undefined,
    };

    customersList.value.push(newCust);
    setCustomer(newCust);
    newCustomerModalOpen.value = false;
    newCustName.value = '';
    newCustPhone.value = '';
    newCustExtra.value = '';
    success(`${terms.value.clientLabel} Registered`, `${newCust.name} selected for active session.`);
};

// Apply Cart Discount
const applyCartDiscount = () => {
    cartDiscountPercent.value = discountInput.value;
    discountModalOpen.value = false;
    success('Discount Applied', `${cartDiscountPercent.value}% order discount applied.`);
};

// Helper to detect if cashier is typing in an editable field (vs readonly barcode input)
const isTypingInInput = (): boolean => {
    if (typeof document === 'undefined') return false;
    const active = document.activeElement as HTMLElement | null;
    if (!active) return false;
    if (active instanceof HTMLInputElement) {
        if (active.readOnly || active.disabled) return false;
        return true;
    }
    const tag = active.tagName.toLowerCase();
    if (tag === 'textarea' || tag === 'select' || active.getAttribute('contenteditable') === 'true') {
        return true;
    }
    return false;
};

// Keyboard listener for POS Shortcuts
const handleKeydown = (e: KeyboardEvent) => {
    // F1 or F2: Focus barcode / item search
    if (e.key === 'F1' || e.key === 'F2') {
        e.preventDefault();
        barcodeInput.value?.focus();
        barcodeInput.value?.select?.();
        return;
    }

    // F12 or Space (when not typing in an input): Pay & Checkout
    if (e.key === 'F12' || (e.code === 'Space' && (e.ctrlKey || !isInputFocused()))) {
        if (!paymentModalOpen.value) {
            e.preventDefault();
            openPaymentModal();
            return;
        }
    }

    // F4: Hold active sale
    if (e.key === 'F4') {
        e.preventDefault();
        triggerHoldSale();
        return;
    }

    // F8: Clear / Cancel Cart
    if (e.key === 'F8') {
        e.preventDefault();
        if (items.value.length > 0) {
            clearCart();
            info('Cart Cleared', 'Active cart was reset.');
        }
        return;
    }

    // Alt key shortcuts in POS
    if (e.altKey && !e.ctrlKey && !e.metaKey) {
        const k = e.key.toLowerCase();
        // Alt + W: Toggle Wholesale / Retail
        if (k === 'w' && terms.value.showWholesaleToggle) {
            e.preventDefault();
            setPricingMode(pricingMode.value === 'retail' ? 'wholesale' : 'retail');
            return;
        }
        // Alt + C: Customer Select
        if (k === 'c') {
            e.preventDefault();
            openNewCustomerModal();
            return;
        }
        // Alt + D: Apply Cart Discount
        if (k === 'd') {
            e.preventDefault();
            openDiscountModal();
            return;
        }
    }

    // F3 or Alt + M: Toggle Cashier Mode (Scanner <-> Manual)
    if (
        (e.key === 'F3' || (e.altKey && !e.ctrlKey && !e.metaKey && e.key.toLowerCase() === 'm')) &&
        isSupermarket.value &&
        allowedCashierModes.value.length > 1
    ) {
        e.preventDefault();
        if (modeLocked.value) {
            info(
                'Mode Locked',
                `Operating mode is locked in ${cashierMode.value === 'scanner' ? '⚡ Scanner' : '☷ Manual'} Mode. Press "U" key to unlock.`,
            );
            return;
        }
        setCashierMode(cashierMode.value === 'scanner' ? 'manual' : 'scanner');
        info('Operating Mode', `Switched to ${cashierMode.value === 'scanner' ? '⚡ Scanner Mode' : '☷ Manual Mode'}`);
        return;
    }

    // L / Alt+L: Lock current cashier mode (persisted across refresh and re-login)
    const isLKey = (e.key === 'l' || e.key === 'L') && !e.ctrlKey && !e.metaKey;
    if (isSupermarket.value && isLKey && (!isTypingInInput() || e.altKey)) {
        e.preventDefault();
        lockMode();
        info(
            'Mode Locked',
            `${cashierMode.value === 'scanner' ? '⚡ Scanner Mode' : '☷ Manual Mode'} locked. Persisted across refresh & re-login. Press "U" to unlock.`,
        );
        return;
    }

    // U / Alt+U: Unlock cashier mode
    const isUKey = (e.key === 'u' || e.key === 'U') && !e.ctrlKey && !e.metaKey;
    if (isSupermarket.value && isUKey && (!isTypingInInput() || e.altKey)) {
        e.preventDefault();
        unlockMode();
        info('Mode Unlocked', 'Cashier mode unlocked. Mode switching is now enabled.');
        return;
    }

    // '/' when not in input: Focus Barcode / Search
    if (!isInputFocused() && e.key === '/') {
        e.preventDefault();
        barcodeInput.value?.focus();
        barcodeInput.value?.select?.();
        return;
    }
};

// ─────────────────────────────────────────────────────────────
// POS TERMINAL CALENDAR & EVENTS
// ─────────────────────────────────────────────────────────────
interface PosCalendarEvent {
    id: string;
    title: string;
    type: 'shift' | 'promo' | 'audit' | 'delivery';
    time?: string;
    badgeVariant?: 'default' | 'secondary' | 'destructive' | 'outline';
    badgeClass: string;
    dotClass: string;
    description?: string;
}

interface PosCalendarGridCell {
    day: number | null;
    key: string | null;
    isToday: boolean;
    isSelected: boolean;
    events: PosCalendarEvent[];
}

const todayDateObj = new Date();
const calendarYear = ref(todayDateObj.getFullYear());
const calendarMonth = ref(todayDateObj.getMonth()); // 0-indexed

function getFormattedDateKey(y: number, m: number, d: number): string {
    return `${y}-${String(m + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

const todayDateKey = computed(() => {
    return getFormattedDateKey(todayDateObj.getFullYear(), todayDateObj.getMonth(), todayDateObj.getDate());
});

const selectedCalendarDate = ref<string>(todayDateKey.value);

const isCurrentMonth = computed(() => {
    return calendarYear.value === todayDateObj.getFullYear() && calendarMonth.value === todayDateObj.getMonth();
});

const calendarMonthLabel = computed(() => {
    return new Date(calendarYear.value, calendarMonth.value, 1).toLocaleString('default', { month: 'long', year: 'numeric' });
});

function prevCalendarMonth() {
    if (calendarMonth.value === 0) {
        calendarMonth.value = 11;
        calendarYear.value--;
    } else {
        calendarMonth.value--;
    }
}

function nextCalendarMonth() {
    if (calendarMonth.value === 11) {
        calendarMonth.value = 0;
        calendarYear.value++;
    } else {
        calendarMonth.value++;
    }
}

function resetCalendarToToday() {
    calendarYear.value = todayDateObj.getFullYear();
    calendarMonth.value = todayDateObj.getMonth();
    selectedCalendarDate.value = todayDateKey.value;
}

// Generate recurring/scheduled monthly events & cashier shifts for POS terminal
const posCalendarEvents = computed<Record<string, PosCalendarEvent[]>>(() => {
    const events: Record<string, PosCalendarEvent[]> = {};
    const y = calendarYear.value;
    const m = String(calendarMonth.value + 1).padStart(2, '0');
    const daysInMonth = new Date(y, calendarMonth.value + 1, 0).getDate();

    for (let day = 1; day <= daysInMonth; day++) {
        const dStr = String(day).padStart(2, '0');
        const key = `${y}-${m}-${dStr}`;
        const dayEvents: PosCalendarEvent[] = [];
        const dateInstance = new Date(y, calendarMonth.value, day);
        const dayOfWeek = dateInstance.getDay(); // 0=Sun, 6=Sat

        const isToday = key === todayDateKey.value;

        // Shift schedule for cashier
        if (dayOfWeek === 0) {
            // Sunday
            if (isToday) {
                dayEvents.push({
                    id: `shift-${key}`,
                    title: `Live Shift: ${authUserName.value}`,
                    type: 'shift',
                    time: '08:00 AM - 04:00 PM',
                    badgeClass: 'border-sky-500/40 bg-sky-500/15 text-sky-700 dark:text-sky-300',
                    dotClass: 'bg-sky-500 animate-pulse',
                    description: 'Active till session & POS register duty.',
                });
            } else if (day % 2 === 0) {
                dayEvents.push({
                    id: `shift-${key}`,
                    title: 'Weekend Shift',
                    type: 'shift',
                    time: '09:00 AM - 05:00 PM',
                    badgeClass: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
                    dotClass: 'bg-emerald-500',
                    description: 'Sunday peak-hour cashier coverage.',
                });
            }
        } else if (dayOfWeek === 6) {
            // Saturday Promo & Shift
            dayEvents.push({
                id: `promo-${key}`,
                title: 'Weekend Super Saver',
                type: 'promo',
                time: 'All Day',
                badgeClass: 'border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300',
                dotClass: 'bg-amber-500',
                description: 'Special weekend promo discounts active at checkout.',
            });
            dayEvents.push({
                id: `shift-${key}`,
                title: isToday ? `Live Shift: ${authUserName.value}` : 'Morning Shift',
                type: 'shift',
                time: '07:30 AM - 03:30 PM',
                badgeClass: isToday
                    ? 'border-sky-500/40 bg-sky-500/15 text-sky-700 dark:text-sky-300'
                    : 'border-emerald-500/40 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
                dotClass: isToday ? 'bg-sky-500 animate-pulse' : 'bg-emerald-500',
                description: 'Standard retail register shift.',
            });
        } else {
            // Weekday shifts & events
            if (isToday) {
                dayEvents.push({
                    id: `shift-${key}`,
                    title: `Active Till: ${authUserName.value}`,
                    type: 'shift',
                    time: '08:00 AM - 05:00 PM',
                    badgeClass: 'border-sky-500/40 bg-sky-500/15 text-sky-700 dark:text-sky-300',
                    dotClass: 'bg-sky-500 animate-pulse',
                    description: 'Current terminal cashier shift in progress.',
                });
            } else if (dayOfWeek % 2 === 1) {
                dayEvents.push({
                    id: `shift-${key}`,
                    title: 'Scheduled Shift',
                    type: 'shift',
                    time: '08:00 AM - 04:30 PM',
                    badgeClass: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
                    dotClass: 'bg-emerald-500',
                    description: 'Assigned floor & checkout duty.',
                });
            }

            // Mid-week deliveries
            if (dayOfWeek === 2 || day === 15) {
                dayEvents.push({
                    id: `delivery-${key}`,
                    title: 'Vendor Stock Delivery',
                    type: 'delivery',
                    time: '11:00 AM',
                    badgeClass: 'border-violet-500/40 bg-violet-500/15 text-violet-700 dark:text-violet-300',
                    dotClass: 'bg-violet-500',
                    description: 'Receiving new inventory shipment at warehouse dock.',
                });
            }

            // Month start / end audits
            if (day === 1 || day === daysInMonth) {
                dayEvents.push({
                    id: `audit-${key}`,
                    title: 'Stock Audit & Reconciliation',
                    type: 'audit',
                    time: '06:00 PM',
                    badgeClass: 'border-rose-500/40 bg-rose-500/15 text-rose-700 dark:text-rose-300',
                    dotClass: 'bg-rose-500',
                    description: 'Physical inventory count and till reconciliation.',
                });
            }
        }

        if (dayEvents.length > 0) {
            events[key] = dayEvents;
        }
    }

    return events;
});

const calendarGridCells = computed<PosCalendarGridCell[]>(() => {
    const year = calendarYear.value;
    const month = calendarMonth.value;
    const firstDayIndex = new Date(year, month, 1).getDay(); // 0=Sun
    const totalDays = new Date(year, month + 1, 0).getDate();
    const cells: PosCalendarGridCell[] = [];

    // Leading blanks
    for (let i = 0; i < firstDayIndex; i++) {
        cells.push({
            day: null,
            key: null,
            isToday: false,
            isSelected: false,
            events: [],
        });
    }

    // Days in month
    for (let d = 1; d <= totalDays; d++) {
        const mm = String(month + 1).padStart(2, '0');
        const dd = String(d).padStart(2, '0');
        const key = `${year}-${mm}-${dd}`;
        const isToday = key === todayDateKey.value;
        const isSelected = key === selectedCalendarDate.value;
        const events = posCalendarEvents.value[key] || [];

        cells.push({
            day: d,
            key,
            isToday,
            isSelected,
            events,
        });
    }

    return cells;
});

const selectedDayEvents = computed<PosCalendarEvent[]>(() => {
    if (!selectedCalendarDate.value) return [];
    return posCalendarEvents.value[selectedCalendarDate.value] || [];
});

const selectedDayFormattedLabel = computed(() => {
    if (!selectedCalendarDate.value) return '';
    const [yStr, mStr, dStr] = selectedCalendarDate.value.split('-');
    const dateObj = new Date(Number(yStr), Number(mStr) - 1, Number(dStr));
    const isToday = selectedCalendarDate.value === todayDateKey.value;
    const formatted = dateObj.toLocaleDateString('default', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
    return isToday ? `Today • ${formatted}` : formatted;
});

function handleSelectCalendarDay(cell: PosCalendarGridCell) {
    if (cell.key) {
        selectedCalendarDate.value = cell.key;
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
    nextTick(() => {
        barcodeInput.value?.focus();
    });

    // Auto-spotlight Page Guide button on first entry in demo mode or after login
    const shouldAutoOpen = isDemo.value && (sessionStorage.getItem('mde_auto_open_guide') === 'true' || !sessionStorage.getItem('mde_pos_guide_prompted'));

    if (shouldAutoOpen) {
        sessionStorage.setItem('mde_pos_guide_prompted', 'true');
        sessionStorage.removeItem('mde_auto_open_guide');
        setTimeout(() => {
            openGuide(0);
        }, 600);
    }
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <Head :title="`${terms.badgeLabel} - Cashier Terminal`" />

    <PosLayout @open-tour="handleOpenTour" @open-tour-step="(step) => openGuide(step)">
        <div
            :class="[
                'relative flex h-full w-full flex-col overflow-hidden',
                isSupermarket && cashierMode === 'scanner' && cartSide === 'left' ? 'lg:flex-row-reverse' : 'lg:flex-row',
            ]"
        >
            <!-- Mobile Navigation Tab Switcher (<lg) -->
            <div class="sticky top-0 z-20 flex shrink-0 items-center justify-between gap-1 border-b border-border/80 bg-card p-1 shadow-sm lg:hidden">
                <button
                    type="button"
                    :class="[
                        'flex flex-1 items-center justify-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-bold transition-all',
                        activeMobileTab === 'catalog'
                            ? 'bg-primary text-primary-foreground shadow'
                            : 'bg-muted/40 text-muted-foreground hover:text-foreground',
                    ]"
                    @click="activeMobileTab = 'catalog'"
                >
                    <Package class="size-3.5" />
                    <span>Catalog ({{ filteredProducts.length }})</span>
                </button>

                <button
                    type="button"
                    :class="[
                        'relative flex flex-1 items-center justify-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-bold transition-all',
                        activeMobileTab === 'cart'
                            ? 'bg-primary text-primary-foreground shadow'
                            : 'bg-muted/40 text-muted-foreground hover:text-foreground',
                    ]"
                    @click="activeMobileTab = 'cart'"
                >
                    <ShoppingCart class="size-3.5" />
                    <span>Cart ({{ itemsCount }})</span>
                    <Badge
                        v-if="items.length > 0"
                        :variant="activeMobileTab === 'cart' ? 'outline' : 'default'"
                        class="ml-1 px-1.5 py-0 font-mono text-[9px] sm:text-[10px]"
                    >
                        {{ formatCurrency(total) }}
                    </Badge>
                </button>
            </div>

            <!-- Left & Center: Product Catalog or Scanner Console -->
            <div
                :class="[
                    'h-full flex-col gap-1.5 overflow-hidden border-r border-border/80 bg-muted/10 p-1.5 transition-all duration-200 sm:gap-2 sm:p-2.5 lg:p-3',
                    activeMobileTab === 'cart' ? 'hidden lg:flex' : 'flex',
                    isSupermarket && cashierMode === 'scanner'
                        ? 'min-h-0 w-full flex-1 lg:w-[410px] lg:flex-initial lg:shrink-0 xl:w-[430px]'
                        : 'min-h-0 flex-1',
                ]"
            >
                <!-- Specialized Header Banner based on Business Vertical -->
                <div class="flex items-center justify-between rounded-xl border bg-card/80 px-2 py-1 text-xs shadow-sm sm:px-3 sm:py-1.5">
                    <div class="flex min-w-0 shrink-0 items-center gap-1.5">
                        <Badge
                            variant="outline"
                            class="shrink-0 border-primary/20 bg-primary/10 text-[10px] font-bold uppercase tracking-wider text-primary"
                        >
                            {{ terms.badgeLabel }}
                        </Badge>
                    </div>

                    <!-- Vertical Specialized Inputs in Top Header -->
                    <div class="flex min-w-0 items-center gap-1.5 font-mono text-[10px] sm:gap-2 sm:text-[11px]">
                        <!-- Pharmacy Rx Input -->
                        <div
                            v-if="terms.showPrescriptions"
                            class="flex items-center gap-1 rounded-md border border-teal-500/20 bg-teal-500/10 px-1.5 py-0.5 text-teal-700 dark:text-teal-300 sm:px-2"
                        >
                            <Pill class="size-3.5 shrink-0" />
                            <input
                                v-model="activeRxNumber"
                                placeholder="Rx # (e.g. RX-8901)"
                                class="h-5 w-20 border-0 bg-transparent p-0 text-[10px] font-bold placeholder:text-teal-600/50 focus:ring-0 sm:w-28 sm:text-[11px]"
                            />
                        </div>

                        <!-- Hardware Site Input -->
                        <div
                            v-if="terms.showDimensionsAndSite"
                            class="flex items-center gap-1 rounded-md border border-amber-500/20 bg-amber-500/10 px-1.5 py-0.5 text-amber-700 dark:text-amber-300 sm:px-2"
                        >
                            <Truck class="size-3.5 shrink-0" />
                            <input
                                v-model="activeDeliverySite"
                                placeholder="Site: Plot / Building"
                                class="h-5 w-24 border-0 bg-transparent p-0 text-[10px] font-bold placeholder:text-amber-600/50 focus:ring-0 sm:w-32 sm:text-[11px]"
                            />
                        </div>

                        <!-- Restaurant Table Input -->
                        <div
                            v-if="terms.showTableManagement"
                            class="flex items-center gap-1 rounded-md border border-orange-500/20 bg-orange-500/10 px-1.5 py-0.5 text-orange-700 dark:text-orange-300 sm:px-2"
                        >
                            <Utensils class="size-3.5 shrink-0" />
                            <input
                                v-model="activeTableNumber"
                                placeholder="Table # (e.g. T-12)"
                                class="h-5 w-16 border-0 bg-transparent p-0 text-[10px] font-bold placeholder:text-orange-600/50 focus:ring-0 sm:w-20 sm:text-[11px]"
                            />
                        </div>

                        <!-- Cashier User & Role Display -->
                        <div class="hidden shrink-0 items-center gap-1.5 rounded-lg border border-border/60 bg-muted/30 px-2 py-0.5 text-xs sm:flex">
                            <div v-if="authUser?.avatar" class="size-4 shrink-0 overflow-hidden rounded-full border border-border/60">
                                <img :src="authUser.avatar" :alt="authUserName" class="size-full object-cover" />
                            </div>
                            <UserCheck v-else class="size-3 shrink-0 text-primary" />
                            <span class="max-w-[130px] truncate text-[11px] font-semibold text-foreground">{{ authUserName }}</span>
                            <Badge variant="secondary" class="h-4 shrink-0 px-1 text-[9px] font-bold capitalize tracking-wider">
                                {{ userRoleName }}
                            </Badge>
                        </div>
                    </div>
                </div>

                <!-- Cashier Operating Mode Switcher (For Supermarket Business Only) -->
                <div
                    v-if="isSupermarket"
                    class="shadow-2xs hidden flex-wrap items-center justify-between gap-2 rounded-xl border bg-card/90 px-2.5 py-1.5 sm:flex sm:px-3"
                >
                    <!-- Unified Operating Mode Segment Switcher -->
                    <div class="flex items-center gap-1.5">
                        <div
                            v-if="allowedCashierModes.length > 1"
                            class="flex items-center gap-1 rounded-lg border border-border/80 bg-muted/60 p-0.5 text-xs"
                        >
                            <button
                                v-if="allowedCashierModes.includes('scanner')"
                                type="button"
                                :class="[
                                    'flex cursor-pointer select-none items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-bold transition-all',
                                    cashierMode === 'scanner'
                                        ? 'bg-amber-500 font-black text-slate-950 shadow-sm'
                                        : 'text-muted-foreground hover:bg-muted/80 hover:text-foreground',
                                ]"
                                title="Scanner Mode: Barcode scans automatically add products to cart"
                                @click="setCashierMode('scanner')"
                            >
                                <span
                                    class="size-1.5 rounded-full"
                                    :class="cashierMode === 'scanner' ? 'animate-pulse bg-slate-950' : 'bg-muted-foreground/60'"
                                ></span>
                                <Zap class="size-3" :class="cashierMode === 'scanner' ? 'fill-current' : ''" />
                                <span>Scanner</span>
                            </button>

                            <button
                                v-if="allowedCashierModes.includes('manual')"
                                type="button"
                                :class="[
                                    'flex cursor-pointer select-none items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-bold transition-all',
                                    cashierMode === 'manual'
                                        ? 'bg-primary font-black text-primary-foreground shadow-sm'
                                        : 'text-muted-foreground hover:bg-muted/80 hover:text-foreground',
                                ]"
                                title="Manual Mode: Click product cards or search manually"
                                @click="setCashierMode('manual')"
                            >
                                <span
                                    class="size-1.5 rounded-full"
                                    :class="cashierMode === 'manual' ? 'bg-primary-foreground' : 'bg-muted-foreground/60'"
                                ></span>
                                <LayoutGrid class="size-3" />
                                <span>Manual</span>
                            </button>
                        </div>

                        <!-- Single Mode Fixed Badge (when only 1 mode is allowed) -->
                        <div
                            v-else
                            class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                        >
                            <span class="size-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                            <Zap v-if="cashierMode === 'scanner'" class="size-3" />
                            <LayoutGrid v-else class="size-3" />
                            <span>{{ cashierMode === 'scanner' ? 'Scanner Mode' : 'Manual Mode' }}</span>
                        </div>
                    </div>

                    <!-- Cart Side Toggle Icons (Scanner Mode only) -->
                    <div v-if="cashierMode === 'scanner'" class="ml-auto flex items-center gap-0.5">
                        <button
                            type="button"
                            :class="[
                                'flex size-7 items-center justify-center rounded-md border transition-all',
                                cartSide === 'left'
                                    ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                    : 'border-border/60 bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            title="Cart on the left"
                            @click="setCartSide('left')"
                        >
                            <ArrowLeft class="size-3.5" />
                        </button>
                        <button
                            type="button"
                            :class="[
                                'flex size-7 items-center justify-center rounded-md border transition-all',
                                cartSide === 'right'
                                    ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                    : 'border-border/60 bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            title="Cart on the right"
                            @click="setCartSide('right')"
                        >
                            <ArrowRight class="size-3.5" />
                        </button>
                    </div>
                </div>

                <!-- Barcode & Search Input Bar (Part 1 Target) -->
                <div
                    id="pos-tour-search"
                    class="relative flex items-center gap-1.5 rounded-xl border border-border/80 bg-card p-1.5 shadow-sm sm:gap-2 sm:p-2"
                >
                    <!-- Marker ① Search & Scan -->
                    <button
                        v-if="isDemo"
                        type="button"
                        @click="openGuide(1)"
                        class="shadow-2xs hidden shrink-0 cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-primary/10 px-2.5 py-1 font-mono text-[10px] font-bold text-primary transition-all hover:bg-primary/20 md:inline-flex"
                        title="Part 1: Barcode Scanner & Search (Click to inspect)"
                    >
                        <span class="relative flex size-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-primary opacity-75"></span>
                            <span class="relative inline-flex size-2 rounded-full bg-primary"></span>
                        </span>
                        <span>① Search</span>
                    </button>

                    <div class="relative flex-1">
                        <DropdownMenu :modal="false" v-model:open="isSearchDropdownOpen">
                            <DropdownMenuTrigger as-child>
                                <div class="relative w-full">
                                    <ScanBarcode class="absolute left-3 top-2.5 size-4 text-primary" />
                                    <input
                                        ref="barcodeInput"
                                        v-model="searchQuery"
                                        type="text"
                                        :placeholder="
                                            isSupermarket
                                                ? cashierMode === 'scanner'
                                                    ? 'Type or scan barcode / product...'
                                                    : 'Search products by name, SKU, or category...'
                                                : terms.searchPlaceholder
                                        "
                                        class="h-8 w-full rounded-lg border-0 bg-muted/40 pl-8 pr-8 text-xs font-medium placeholder:text-muted-foreground focus:bg-background focus:ring-2 focus:ring-primary sm:h-9 sm:pl-9 sm:pr-32"
                                        @click.stop="searchDropdownDismissed = false"
                                        @focus="searchDropdownDismissed = false"
                                        @keydown.space.stop
                                        @keydown.down.prevent="navigateSearchHighlight(1)"
                                        @keydown.up.prevent="navigateSearchHighlight(-1)"
                                        @keydown.enter.prevent="handleBarcodeSubmit"
                                        @keydown.esc="searchQuery = ''"
                                    />
                                    <!-- Quick Clear / Delete Query Button -->
                                    <button
                                        v-if="searchQuery"
                                        type="button"
                                        class="absolute right-2 top-2 z-10 flex size-5 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground sm:right-28"
                                        title="Clear search (Esc)"
                                        @click.stop="
                                            searchQuery = '';
                                            barcodeInput?.focus();
                                        "
                                    >
                                        <X class="size-3" />
                                    </button>
                                </div>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="start"
                                :side-offset="6"
                                class="z-50 max-h-80 w-[var(--radix-dropdown-menu-trigger-width)] min-w-[var(--radix-dropdown-menu-trigger-width)] max-w-[var(--radix-dropdown-menu-trigger-width)] overflow-y-auto rounded-xl border border-border/80 bg-popover/95 p-1.5 shadow-xl backdrop-blur-md"
                                @open-auto-focus.prevent
                                @close-auto-focus.prevent
                            >
                                <DropdownMenuLabel
                                    class="flex items-center justify-between px-2 py-1 text-[11px] font-semibold text-muted-foreground"
                                >
                                    <div class="flex items-center gap-1.5">
                                        <Search class="size-3 text-primary" />
                                        <span>Product Suggestions ({{ autoSearchMatches.length }})</span>
                                    </div>
                                    <span class="max-w-[120px] truncate font-mono text-[10px] font-bold text-foreground"
                                        >Filter: "{{ searchQuery }}"</span
                                    >
                                </DropdownMenuLabel>
                                <DropdownMenuSeparator />
                                <div v-if="autoSearchMatches.length === 0" class="py-3 text-center text-xs text-muted-foreground">
                                    No products matching "{{ searchQuery }}"
                                </div>
                                <DropdownMenuItem
                                    v-for="(product, idx) in autoSearchMatches"
                                    :key="product.id"
                                    :class="[
                                        'flex cursor-pointer items-center justify-between gap-2.5 rounded-lg px-2.5 py-2 text-xs transition-colors',
                                        idx === searchHighlightedIndex
                                            ? 'bg-accent text-accent-foreground ring-1 ring-primary/40'
                                            : 'hover:bg-muted focus:bg-accent focus:text-accent-foreground',
                                    ]"
                                    @mouseenter="searchHighlightedIndex = idx"
                                    @select="selectAutoSearchResult(product)"
                                >
                                    <div class="flex min-w-0 flex-1 flex-col">
                                        <div class="flex items-center gap-1.5 truncate">
                                            <span class="truncate text-xs font-bold text-foreground">{{ product.name }}</span>
                                            <Badge v-if="product.category" variant="outline" class="shrink-0 px-1 py-0 text-[9px] font-medium">
                                                {{ product.category }}
                                            </Badge>
                                        </div>
                                        <div class="flex items-center gap-1.5 truncate font-mono text-[10px] text-muted-foreground">
                                            <span>{{ product.barcode || product.sku || 'N/A' }}</span>
                                            <span v-if="product.stock !== undefined" class="text-foreground/70">• Stock: {{ product.stock }}</span>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 items-center gap-2">
                                        <span class="font-mono text-xs font-black text-emerald-600 dark:text-emerald-400">
                                            {{ formatCurrency(pricingMode === 'wholesale' ? product.wholesalePrice : product.retailPrice) }}
                                        </span>
                                        <Badge v-if="getCartQuantity(product.id) > 0" variant="secondary" class="px-1.5 py-0 text-[9px] font-bold">
                                            {{ getCartQuantity(product.id) }} in cart
                                        </Badge>
                                    </div>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <div
                            v-if="!isSupermarket"
                            class="pointer-events-none absolute right-2 top-2 hidden select-none items-center gap-1.5 rounded-md border border-emerald-500/20 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 sm:flex"
                        >
                            <span class="size-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                            <span>Scanner Ready</span>
                        </div>
                        <div
                            v-else-if="cashierMode === 'scanner'"
                            class="pointer-events-none absolute right-2 top-2 hidden select-none items-center gap-1.5 rounded-md border border-emerald-500/20 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 sm:flex"
                        >
                            <span class="size-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                            <span>● Scanner Ready</span>
                        </div>
                        <div
                            v-else
                            class="pointer-events-none absolute right-2 top-2 hidden select-none items-center gap-1.5 rounded-md border border-sky-500/20 bg-sky-500/10 px-2 py-0.5 text-[10px] font-semibold text-sky-600 dark:text-sky-400 sm:flex"
                        >
                            <span class="size-1.5 rounded-full border border-sky-500 bg-transparent"></span>
                            <span>○ Manual Mode</span>
                        </div>
                    </div>

                    <!-- Mobile Camera Scanner Button (Mobile Mode Only) — toggles inline panel -->
                    <Button
                        v-if="!isSupermarket || allowedCashierModes.includes('scanner')"
                        variant="outline"
                        size="sm"
                        :class="[
                            'inline-flex h-8 w-8 shrink-0 items-center justify-center gap-1.5 border-primary/30 px-0 text-xs font-bold text-primary shadow-sm sm:h-9 sm:w-auto sm:px-2.5 lg:hidden',
                            inlineScannerOpen ? 'border-primary/60 bg-primary/20' : 'bg-primary/10 hover:bg-primary/20',
                        ]"
                        @click="inlineScannerOpen = !inlineScannerOpen"
                        title="Toggle Camera Barcode Scanner"
                    >
                        <ScanBarcode class="size-4 text-primary" />
                        <span class="hidden sm:inline">Scan</span>
                    </Button>

                    <!-- Category Quick Select Pills (Desktop) (Manual Mode Only) -->
                    <div
                        v-if="!isSupermarket || cashierMode !== 'scanner'"
                        class="scrollbar-none hidden max-w-[320px] items-center gap-1 overflow-x-auto py-0.5 sm:flex"
                    >
                        <button
                            v-for="cat in categories.slice(0, 4)"
                            :key="cat"
                            type="button"
                            :class="[
                                'cursor-pointer whitespace-nowrap rounded-lg px-2.5 py-1 text-xs font-semibold transition-all',
                                selectedCategory === cat
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'bg-muted/60 text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                            @click="selectedCategory = cat"
                        >
                            {{ cat }}
                        </button>
                    </div>
                </div>

                <!-- Inline Camera Scanner Panel (Mobile Only — toggled by scan button) -->
                <InlineCameraScanner v-model:open="inlineScannerOpen" class="lg:hidden" @scan="handleCameraScan" />

                <!-- Product Not Found Notification Banner (Scanner Mode & Hybrid) -->
                <div
                    v-if="showNotFoundBanner"
                    class="flex items-center justify-between gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 p-2 text-xs text-amber-800 dark:text-amber-200 sm:p-2.5"
                >
                    <div class="flex min-w-0 items-center gap-2">
                        <AlertCircle class="size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                        <span class="truncate font-bold"
                            >Product not found: <span class="font-mono underline">{{ notFoundBarcode }}</span></span
                        >
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <Button
                            v-if="allowedCashierModes.includes('manual')"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7 border-amber-500/40 bg-background px-2.5 text-[11px] font-bold text-foreground hover:bg-amber-500/10"
                            @click="handleSearchNotFound"
                        >
                            <Search class="mr-1 size-3" />
                            Search Product
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            class="shadow-xs h-7 bg-amber-600 px-2.5 text-[11px] font-bold text-white hover:bg-amber-700"
                            @click="openQuickAddProduct(notFoundBarcode)"
                        >
                            <Plus class="mr-1 size-3" />
                            Add Product
                        </Button>
                        <button
                            type="button"
                            class="cursor-pointer rounded p-1 text-muted-foreground hover:text-foreground"
                            title="Dismiss notification"
                            @click="showNotFoundBanner = false"
                        >
                            <X class="size-3.5" />
                        </button>
                    </div>
                </div>

                <!-- Scanner Mode Status Hint Bar (Hidden on Mobile) -->
                <div
                    v-if="isSupermarket && cashierMode === 'scanner'"
                    class="hidden items-center justify-between rounded-lg border border-amber-500/20 bg-amber-500/5 px-3 py-1 text-[11px] font-medium text-amber-800 dark:text-amber-300 sm:flex"
                >
                    <div class="flex items-center gap-1.5">
                        <Zap class="size-3 shrink-0 fill-current text-amber-600 dark:text-amber-400" />
                        <span
                            >Scanner Mode: Scans add directly to cart. Rescan increases quantity.
                            {{ modeLocked ? '(Locked: press "U" to unlock)' : '(Press "L" to lock mode)' }}</span
                        >
                    </div>
                    <span class="hidden font-mono text-[10px] text-muted-foreground lg:inline">Input auto-focused</span>
                </div>

                <!-- Brand Filter Bar (Manual Mode) -->
                <div
                    v-if="cashierMode === 'manual' && brands.length > 2"
                    class="scrollbar-none flex items-center gap-1.5 overflow-x-auto py-0.5 text-xs"
                >
                    <span class="shrink-0 text-[11px] font-semibold text-muted-foreground">Brand:</span>
                    <button
                        v-for="b in brands"
                        :key="b"
                        type="button"
                        :class="[
                            'shrink-0 cursor-pointer whitespace-nowrap rounded-md border px-2.5 py-0.5 text-[11px] font-medium transition-all',
                            selectedBrand === b
                                ? 'border-primary bg-primary/20 font-bold text-primary'
                                : 'border-border/70 bg-card text-muted-foreground hover:text-foreground',
                        ]"
                        @click="selectedBrand = b"
                    >
                        {{ b }}
                    </button>
                </div>

                <!-- Category Pills (Horizontal List) & Part 2 Marker (Hidden in Scanner Mode) -->
                <div v-if="!isSupermarket || cashierMode !== 'scanner'" class="flex items-center justify-between gap-2 pb-1">
                    <div class="scrollbar-none flex flex-1 items-center gap-1.5 overflow-x-auto text-xs">
                        <button
                            v-for="cat in categories"
                            :key="cat"
                            type="button"
                            :class="[
                                'shrink-0 cursor-pointer whitespace-nowrap rounded-full border px-3 py-1 text-xs font-semibold transition-all',
                                selectedCategory === cat
                                    ? 'border-primary bg-primary font-bold text-primary-foreground shadow-sm'
                                    : 'border-border/80 bg-card text-muted-foreground hover:border-primary/40 hover:text-foreground',
                            ]"
                            @click="selectedCategory = cat"
                        >
                            {{ cat }}
                        </button>
                    </div>

                    <!-- Marker ② Catalog Grid -->
                    <button
                        v-if="isDemo"
                        type="button"
                        @click="openGuide(2)"
                        class="shadow-2xs hidden shrink-0 cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-primary/10 px-2.5 py-1 font-mono text-[10px] font-bold text-primary transition-all hover:bg-primary/20 sm:inline-flex"
                        title="Part 2: Product Catalog & Live Stock (Click to inspect)"
                    >
                        <span class="relative flex size-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-primary opacity-75"></span>
                            <span class="relative inline-flex size-2 rounded-full bg-primary"></span>
                        </span>
                        <span>② Catalog</span>
                    </button>
                </div>

                <!-- Product Catalog (Mobile List Layout per reference + Desktop Grid) (Hidden in Scanner Mode) -->
                <div
                    v-if="!isSupermarket || cashierMode !== 'scanner'"
                    id="pos-tour-catalog"
                    class="relative flex-1 overflow-y-auto pb-20 pr-1 sm:pb-16 lg:pb-0"
                >
                    <!-- Mobile List View (<sm) strictly matching reference layout using default UI components & icons -->
                    <div class="flex flex-col gap-2 sm:hidden">
                        <div
                            v-for="product in filteredProducts"
                            :key="`m-${product.id}`"
                            class="shadow-2xs group relative flex cursor-pointer select-none items-center justify-between gap-2.5 rounded-xl border border-border/80 bg-card p-2.5 transition-all hover:border-primary/50 active:scale-[0.99]"
                            tabindex="0"
                            @click="handleProductClick(product)"
                            @keydown.enter.prevent="handleProductClick(product)"
                        >
                            <!-- Default UI icon container (no image files, clean standard icons) -->
                            <div class="relative flex size-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <Pill v-if="terms.showPrescriptions" class="size-6" />
                                <Utensils v-else-if="terms.showTableManagement" class="size-6" />
                                <Smartphone v-else-if="terms.showSerialWarranty" class="size-6" />
                                <Package v-else class="size-6" />
                                <span
                                    v-if="getCartQuantity(product.id) > 0"
                                    class="shadow-xs absolute -right-1.5 -top-1.5 flex size-4 items-center justify-center rounded-full bg-primary font-mono text-[9px] font-black text-primary-foreground"
                                >
                                    {{ getCartQuantity(product.id) }}
                                </span>
                            </div>

                            <!-- Product Info: Name, SKU, Price in green -->
                            <div class="min-w-0 flex-1 space-y-0.5">
                                <h4 class="truncate text-xs font-bold leading-tight text-foreground">{{ product.name }}</h4>
                                <p class="truncate font-mono text-[11px] text-muted-foreground">
                                    {{ product.sku || product.barcode || 'SKU-000' }}
                                </p>
                                <p class="font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400">
                                    {{ formatCurrency(pricingMode === 'wholesale' ? product.wholesalePrice : product.retailPrice) }}
                                </p>
                            </div>

                            <!-- Stock Status Badge & Quantity Count -->
                            <div class="flex shrink-0 flex-col items-end gap-1 text-right">
                                <Badge
                                    variant="outline"
                                    :class="[
                                        'rounded-full px-2 py-0.5 font-mono text-[9px] font-bold',
                                        product.stock === 0
                                            ? 'border-rose-500/30 bg-rose-500/10 text-rose-600 dark:text-rose-400'
                                            : product.stock <= 5
                                              ? 'border-amber-500/30 bg-amber-500/10 text-amber-600 dark:text-amber-400'
                                              : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
                                    ]"
                                >
                                    {{ product.stock === 0 ? 'Out of Stock' : product.stock <= 5 ? 'Low Stock' : 'In Stock' }}
                                </Badge>
                                <span class="font-mono text-[10px] text-muted-foreground"> {{ product.stock }} {{ product.unit || 'pcs' }} </span>
                            </div>

                            <!-- Circular Add Button (+) -->
                            <Button
                                type="button"
                                size="icon"
                                class="size-8 shrink-0 rounded-full bg-primary text-primary-foreground shadow-sm transition-transform hover:bg-primary/90 active:scale-90"
                                title="Add to cart"
                                @click.stop="handleProductClick(product)"
                            >
                                <Plus class="size-4 stroke-[2.5]" />
                            </Button>
                        </div>
                    </div>

                    <!-- Desktop Grid View (>=sm) -->
                    <div class="hidden sm:grid sm:grid-cols-3 sm:gap-2.5 md:grid-cols-3 xl:grid-cols-4">
                        <div
                            v-for="product in filteredProducts"
                            :key="product.id"
                            class="shadow-2xs group relative flex cursor-pointer select-none flex-col justify-between rounded-lg border border-border/80 bg-card p-1.5 transition-all hover:border-primary hover:shadow-md active:scale-95 sm:rounded-xl sm:p-3 sm:shadow-sm"
                            tabindex="0"
                            @click="handleProductClick(product)"
                            @keydown.enter.prevent="handleProductClick(product)"
                        >
                            <div class="space-y-1 sm:space-y-1.5">
                                <div class="flex items-start justify-between gap-1">
                                    <Badge
                                        variant="outline"
                                        class="truncate border-primary/20 bg-primary/5 font-mono text-[9px] font-bold uppercase text-primary sm:text-[10px]"
                                    >
                                        {{ product.category }}
                                    </Badge>
                                    <Badge
                                        :variant="product.stock <= 5 ? 'destructive' : product.stock <= 15 ? 'warning' : 'outline'"
                                        class="shrink-0 px-1.5 py-0 font-mono text-[9px] sm:text-[10px]"
                                    >
                                        {{ product.stock }} {{ product.unit || '' }}
                                    </Badge>
                                </div>
                                <div>
                                    <h4 class="line-clamp-2 text-xs font-bold leading-tight text-foreground">{{ product.name }}</h4>

                                    <!-- Specialized Vertical Subtitle -->
                                    <p
                                        v-if="product.genericName"
                                        class="mt-0.5 truncate text-[10px] font-medium italic text-teal-600 dark:text-teal-400"
                                    >
                                        Rx: {{ product.genericName }}
                                    </p>
                                    <p
                                        v-else-if="product.specifications"
                                        class="mt-0.5 truncate font-mono text-[10px] text-amber-600 dark:text-amber-400"
                                    >
                                        {{ product.specifications }}
                                    </p>
                                    <p
                                        v-else-if="product.modifiers"
                                        class="mt-0.5 truncate text-[10px] font-medium text-orange-600 dark:text-orange-400"
                                    >
                                        {{ product.modifiers }}
                                    </p>
                                    <p
                                        v-else-if="product.serialNumber"
                                        class="mt-0.5 truncate font-mono text-[10px] text-violet-600 dark:text-violet-400"
                                    >
                                        S/N: {{ product.serialNumber }}
                                    </p>
                                    <p v-else class="mt-0.5 truncate text-[10px] text-muted-foreground">
                                        {{ product.brand ? `${product.brand} • ` : '' }}{{ product.sku }}
                                    </p>
                                </div>
                            </div>

                            <!-- Expiry or Dosage Pill for Pharmacy -->
                            <div
                                v-if="product.expiryDate"
                                class="mt-1 flex items-center gap-1.5 font-mono text-[9px] text-muted-foreground sm:text-[10px]"
                            >
                                <span>Batch: {{ product.batchNumber }}</span>
                                <span class="font-bold text-teal-600">Exp: {{ product.expiryDate }}</span>
                            </div>

                            <div class="mt-2 flex items-center justify-between border-t border-border/50 pt-2 font-mono sm:mt-3">
                                <div>
                                    <span class="block font-sans text-[9px] text-muted-foreground sm:text-[10px]">
                                        {{ pricingMode === 'wholesale' ? 'Wholesale' : 'Price' }}
                                    </span>
                                    <span class="text-xs font-bold text-primary sm:text-sm">
                                        {{ formatCurrency(pricingMode === 'wholesale' ? product.wholesalePrice : product.retailPrice) }}
                                    </span>
                                </div>
                                <div
                                    class="flex size-6 shrink-0 items-center justify-center rounded-lg bg-muted font-bold text-muted-foreground transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                                    title="Add to cart"
                                >
                                    <Plus class="size-3.5" />
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="filteredProducts.length === 0" class="py-16 text-center text-xs text-muted-foreground">
                        <Package class="mx-auto mb-2 size-8 opacity-40" />
                        <p class="text-sm font-semibold">No {{ terms.itemsPlural.toLowerCase() }} found</p>
                        <p class="mt-0.5 text-muted-foreground">Try searching with a different term or category.</p>
                    </div>
                </div>

                <!-- Scanner Mode Station Panel (Cards hidden, cart expanded) -->
                <div
                    v-else-if="isSupermarket && cashierMode === 'scanner'"
                    class="flex h-full min-h-0 flex-1 flex-col justify-between gap-3 overflow-y-auto rounded-xl border border-dashed border-border/80 bg-muted/20 p-3 sm:gap-4 sm:p-4"
                >
                    <!-- Last Scanned Product Details Card -->
                    <div
                        v-if="lastScannedProduct"
                        class="flex flex-1 flex-col justify-between gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-4"
                    >
                        <div class="flex items-center justify-between">
                            <span
                                class="flex items-center gap-1.5 font-mono text-[10px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400"
                            >
                                <Zap class="size-3.5 fill-current" /> Last Scanned Item
                            </span>
                            <span class="font-mono text-[10px] text-muted-foreground">{{ lastScanTime }}</span>
                        </div>
                        <div class="my-auto space-y-1 py-2">
                            <h4 class="text-sm font-bold leading-tight text-foreground sm:text-base">{{ lastScannedProduct.name }}</h4>
                            <div class="flex items-center gap-2 font-mono text-xs text-muted-foreground">
                                <span>SKU/Barcode: {{ lastScannedProduct.barcode || lastScannedProduct.sku }}</span>
                                <span>•</span>
                                <span>Stock: {{ lastScannedProduct.stock }}</span>
                            </div>
                        </div>
                        <div class="flex items-center justify-between border-t border-emerald-500/20 pt-2 font-mono">
                            <div>
                                <span class="block font-sans text-[10px] text-muted-foreground">Price</span>
                                <span class="text-base font-bold text-emerald-600 dark:text-emerald-400">
                                    {{
                                        formatCurrency(
                                            pricingMode === 'wholesale' ? lastScannedProduct.wholesalePrice : lastScannedProduct.retailPrice,
                                        )
                                    }}
                                </span>
                            </div>
                            <Badge
                                variant="outline"
                                class="border-emerald-500/30 bg-emerald-500/10 font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400"
                            >
                                {{ getCartQuantity(lastScannedProduct.id) }} in cart
                            </Badge>
                        </div>
                    </div>

                    <div
                        v-else
                        class="shadow-xs flex flex-1 flex-col justify-between gap-4 rounded-xl border border-border/60 bg-card p-4 text-center sm:p-6"
                    >
                        <!-- Business Logo / Scan Icon -->
                        <div class="pt-1 sm:pt-0">
                            <div
                                v-if="currentTenant.logo"
                                class="mx-auto flex items-center justify-center overflow-hidden rounded-xl border border-border/60 bg-muted/20 p-1.5 shadow-sm transition-all"
                                :class="businessWebsite ? 'size-16 sm:size-20' : 'size-20 sm:size-24'"
                            >
                                <img :src="currentTenant.logo" :alt="`${businessDisplayName} logo`" class="size-full object-contain" />
                            </div>
                            <div
                                v-else
                                class="mx-auto flex size-14 items-center justify-center rounded-xl border border-primary/20 bg-primary/10 sm:size-16"
                            >
                                <ScanBarcode class="size-7 text-primary sm:size-8" />
                            </div>
                        </div>

                        <!-- Business Profile Info: Name, Slogan & Website -->
                        <div class="my-auto space-y-1.5 py-2">
                            <h3 class="text-base font-black tracking-tight text-foreground sm:text-lg">{{ businessDisplayName }}</h3>
                            <p class="text-xs font-medium italic text-muted-foreground sm:text-sm">"{{ businessSlogan }}"</p>
                            <!-- Only show website badge if a website is explicitly included -->
                            <div v-if="businessWebsite" class="pt-1">
                                <a
                                    :href="businessWebsiteUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="shadow-2xs inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-full border border-primary/25 bg-primary/10 px-3 py-1 font-mono text-xs font-semibold text-primary transition-all hover:bg-primary/20 hover:underline"
                                    title="Open official website in new tab"
                                >
                                    <Globe class="size-3.5 text-primary" />
                                    <span>{{ businessWebsite }}</span>
                                    <ExternalLink class="size-3 opacity-70" />
                                </a>
                            </div>
                        </div>

                        <!-- Powered by M-Pesa Badge -->
                        <div class="flex flex-col items-center justify-center gap-1.5 border-t border-border/50 pt-3">
                            <div
                                class="inline-flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 dark:bg-emerald-950/30"
                            >
                                <img src="/images/mpesa-logo.svg" alt="M-PESA" class="h-5 w-auto object-contain" />
                                <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">
                                    Powered by M-PESA
                                </span>
                            </div>
                            <span class="font-mono text-[10px] text-muted-foreground"> Instant Daraja STK Push & C2B Integrated </span>
                        </div>
                    </div>

                    <!-- Scan Mode Info (Hidden on Mobile) -->
                    <div class="hidden space-y-2 sm:block">
                        <div class="flex items-center gap-2 text-xs font-semibold text-muted-foreground">
                            <ScanBarcode class="size-4 text-primary" />
                            <span>Scanner Mode Active</span>
                        </div>

                        <div class="grid grid-cols-1 gap-1.5 text-xs">
                            <div class="flex items-center justify-between rounded-lg border border-border/60 bg-card p-2.5">
                                <span class="text-muted-foreground">Scan / Add Item</span>
                                <kbd class="rounded border bg-muted px-2 py-0.5 font-mono text-[10px] font-bold">↵ Enter</kbd>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-border/60 bg-card p-2.5">
                                <span class="text-muted-foreground">Checkout</span>
                                <kbd class="rounded border bg-muted px-2 py-0.5 font-mono text-[10px] font-bold">F12</kbd>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-border/60 bg-card p-2.5">
                                <span class="text-muted-foreground">Hold Sale</span>
                                <kbd class="rounded border bg-muted px-2 py-0.5 font-mono text-[10px] font-bold">F4</kbd>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-border/60 bg-card p-2.5">
                                <span class="text-muted-foreground">Clear Cart</span>
                                <kbd class="rounded border bg-muted px-2 py-0.5 font-mono text-[10px] font-bold">F8</kbd>
                            </div>
                        </div>
                    </div>

                    <!-- Switch to Manual Mode -->
                    <div v-if="allowedCashierModes.includes('manual')" class="pt-1">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-9 w-full justify-center gap-2 text-xs font-medium"
                            @click="setCashierMode('manual')"
                        >
                            <LayoutGrid class="size-3.5" />
                            <span>Switch to Manual Mode</span>
                        </Button>
                    </div>

                    <!-- MDE POS Footer Showing Current Mode -->
                    <div class="mt-auto border-t border-border/60 pt-3">
                        <div class="flex items-center justify-between rounded-lg bg-muted/40 px-3 py-2 text-[11px]">
                            <span class="font-bold tracking-tight text-foreground/80">MDE POS</span>
                            <div class="flex items-center gap-1.5 font-medium">
                                <span class="text-muted-foreground">Mode:</span>
                                <span
                                    class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[10px] font-bold"
                                    :class="
                                        cashierMode === 'scanner'
                                            ? 'bg-amber-500/15 text-amber-700 dark:text-amber-400'
                                            : 'bg-primary/15 text-primary'
                                    "
                                >
                                    <Zap v-if="cashierMode === 'scanner'" class="size-3" />
                                    <LayoutGrid v-else class="size-3" />
                                    {{ cashierMode === 'scanner' ? 'Continuous Scanner' : 'Manual Card Browsing' }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Floating Mobile Cart Bar (When viewing catalog on mobile with items in cart) -->
                <div v-if="items.length > 0" class="absolute bottom-3 left-3 right-3 z-30 lg:hidden">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between rounded-xl bg-primary px-4 py-3 text-sm font-bold text-primary-foreground shadow-xl transition-all hover:bg-primary/90 active:scale-[0.98]"
                        @click="activeMobileTab = 'cart'"
                    >
                        <div class="flex items-center gap-2">
                            <ShoppingCart class="size-4" />
                            <span>View Cart ({{ itemsCount }} {{ itemsCount === 1 ? 'item' : 'items' }})</span>
                        </div>
                        <div class="font-mono text-base font-black">{{ formatCurrency(total) }} →</div>
                    </button>
                </div>
            </div>

            <!-- Right: Interactive Shopping Cart & Cashier Engine (Expanded in Scanner Mode) -->
            <div
                id="pos-tour-cart"
                :class="[
                    'relative min-h-0 flex-col border-l border-border/80 bg-card shadow-lg transition-all duration-200',
                    activeMobileTab === 'catalog' ? 'hidden lg:flex' : 'flex flex-1',
                    isSupermarket && cashierMode === 'scanner' ? 'w-full max-w-none flex-1' : 'w-full max-w-none lg:max-w-md xl:max-w-lg',
                ]"
            >
                <!-- Cart Top Header: Client, Price Tier & Order Actions -->
                <div class="shrink-0 space-y-1 border-b border-border/70 bg-muted/20 p-1.5 sm:space-y-2 sm:p-3">
                    <!-- Marker ③ Customer & Active Cart Badge -->
                    <div v-if="isDemo" class="hidden items-center justify-between sm:flex">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Active Customer Ticket</span>
                        <button
                            type="button"
                            @click="openGuide(3)"
                            class="shadow-2xs inline-flex cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-primary/10 px-2.5 py-0.5 font-mono text-[10px] font-bold text-primary transition-all hover:bg-primary/20"
                            title="Part 3: Customer Profile & Order Ledger (Click to inspect)"
                        >
                            <span class="relative flex size-2">
                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-primary opacity-75"></span>
                                <span class="relative inline-flex size-2 rounded-full bg-primary"></span>
                            </span>
                            <span>③ Customer & Items</span>
                        </button>
                    </div>

                    <!-- Mobile Back to Catalog Button -->
                    <div class="flex items-center justify-between border-b border-border/60 pb-1 lg:hidden">
                        <button
                            type="button"
                            class="flex items-center gap-1.5 text-xs font-semibold text-primary hover:underline"
                            @click="activeMobileTab = 'catalog'"
                        >
                            <ArrowLeft class="size-3.5" />
                            <span>← Add More Products</span>
                        </button>
                        <span class="font-mono text-xs font-bold text-muted-foreground">{{ itemsCount }} items</span>
                    </div>

                    <!-- Client Selector + Hold / Held / Clear inline -->
                    <div v-if="hasModule('customers')" class="flex items-center gap-1.5">
                        <select
                            :value="customer.id"
                            class="h-8 min-w-0 flex-1 rounded-lg border border-input bg-background px-2.5 text-xs font-semibold"
                            @change="
                                (e: any) => {
                                    const c = customersList.find((x) => x.id === e.target.value);
                                    if (c) setCustomer(c);
                                }
                            "
                        >
                            <option v-for="c in customersList" :key="c.id" :value="c.id">{{ c.name }} ({{ c.group }})</option>
                        </select>

                        <!-- Held Orders -->
                        <Button
                            variant="ghost"
                            size="sm"
                            class="relative h-8 shrink-0 gap-1 px-2 text-xs text-muted-foreground hover:text-foreground"
                            @click="openHoldDrawer"
                        >
                            <PauseCircle class="size-3.5" />
                            <span class="hidden sm:inline">Held</span>
                            <Badge v-if="heldSales.length > 0" variant="destructive" class="px-1 py-0 text-[9px]">
                                {{ heldSales.length }}
                            </Badge>
                        </Button>

                        <!-- Hold Sale -->
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-8 shrink-0 gap-1 px-2 text-xs text-muted-foreground hover:text-amber-600"
                            :disabled="items.length === 0"
                            @click="triggerHoldSale"
                        >
                            <Play class="size-3.5" />
                            <span class="hidden sm:inline">Hold</span>
                        </Button>

                        <!-- Clear Cart -->
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-8 shrink-0 px-1.5 text-xs text-muted-foreground hover:text-rose-600"
                            :disabled="items.length === 0"
                            @click="clearCart"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>
                    <div v-else class="flex items-center justify-end gap-1.5">
                        <!-- Held Orders (no customers module) -->
                        <Button
                            variant="ghost"
                            size="sm"
                            class="relative h-8 gap-1 px-2 text-xs text-muted-foreground hover:text-foreground"
                            @click="openHoldDrawer"
                        >
                            <PauseCircle class="size-3.5" />
                            <span class="hidden sm:inline">Held</span>
                            <Badge v-if="heldSales.length > 0" variant="destructive" class="px-1 py-0 text-[9px]">
                                {{ heldSales.length }}
                            </Badge>
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-8 gap-1 px-2 text-xs text-muted-foreground hover:text-amber-600"
                            :disabled="items.length === 0"
                            @click="triggerHoldSale"
                        >
                            <Play class="size-3.5" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-8 px-1.5 text-xs text-muted-foreground hover:text-rose-600"
                            :disabled="items.length === 0"
                            @click="clearCart"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>

                    <!-- Credit / Insurance indicator -->
                    <div
                        v-if="customer.creditLimit > 0"
                        class="flex items-center justify-between rounded-md bg-amber-500/10 px-2.5 py-1 text-[11px] text-amber-800 dark:text-amber-300"
                    >
                        <span>Credit Limit: {{ formatCurrency(customer.creditLimit) }}</span>
                        <span class="font-bold">Balance: {{ formatCurrency(customer.currentBalance) }}</span>
                    </div>
                    <div
                        v-else-if="customer.insurancePolicyNo"
                        class="flex items-center justify-between rounded-md bg-teal-500/10 px-2.5 py-1 text-[11px] text-teal-800 dark:text-teal-300"
                    >
                        <span>Insurance: {{ customer.insuranceProvider }} ({{ customer.insurancePolicyNo }})</span>
                        <span class="font-bold">Co-pay Active</span>
                    </div>
                </div>

                <!-- Line Items Scrollable List -->
                <div class="min-h-0 flex-1 space-y-1.5 overflow-y-auto p-2 sm:space-y-0 sm:divide-y sm:divide-border/60 sm:p-3">
                    <!-- Scanner Mode Header (Shows column headers for clean horizontal alignment in expanded cart) -->
                    <div
                        v-if="isSupermarket && cashierMode === 'scanner' && items.length > 0"
                        class="mb-1 hidden items-center justify-between border-b border-border/60 px-2 pb-2 font-mono text-[11px] font-bold uppercase tracking-wider text-muted-foreground md:flex"
                    >
                        <div class="min-w-[200px] flex-1">Item Description</div>
                        <div class="w-24 text-right">Unit Price</div>
                        <div class="w-36 text-center">Quantity</div>
                        <div class="w-20 text-center">Discount</div>
                        <div class="w-28 text-right">Subtotal</div>
                        <div class="w-10 text-right"></div>
                    </div>

                    <div
                        v-for="item in items"
                        :key="item.product.id"
                        :class="[
                            'group transition-colors',
                            isSupermarket && cashierMode === 'scanner'
                                ? 'rounded-lg border border-border/70 bg-muted/20 px-2.5 py-2 hover:bg-muted/40 md:flex md:items-center md:justify-between md:gap-4 md:border-0 md:bg-transparent md:px-2 md:py-2.5'
                                : 'space-y-1.5 rounded-lg border border-border/70 bg-muted/20 px-2.5 py-2.5 first:pt-2.5 last:pb-2.5 hover:bg-muted/40 sm:rounded-none sm:border-0 sm:bg-transparent sm:px-0 sm:first:pt-0 sm:last:pb-0',
                        ]"
                    >
                        <!-- Scanner Mode Layout (Clean, highly visible horizontal alignment) -->
                        <template v-if="isSupermarket && cashierMode === 'scanner'">
                            <!-- Desktop view (md and up): Perfectly aligned single row -->
                            <div class="hidden w-full md:flex md:items-center md:justify-between md:gap-4">
                                <!-- 1. Description -->
                                <div class="min-w-[200px] flex-1">
                                    <h5 class="truncate text-xs font-bold leading-tight text-foreground sm:text-sm" :title="item.product.name">
                                        {{ item.product.name }}
                                    </h5>
                                    <div class="mt-0.5 flex items-center gap-2 font-mono text-[10px] text-muted-foreground">
                                        <span v-if="item.product.barcode || item.product.sku">
                                            {{ item.product.barcode || item.product.sku }}
                                        </span>
                                        <span v-if="item.product.dosage" class="font-medium text-teal-600 dark:text-teal-400">
                                            • {{ item.product.dosage }}
                                        </span>
                                        <span v-if="item.product.serialNumber" class="text-violet-600"> • S/N: {{ item.product.serialNumber }} </span>
                                    </div>
                                </div>

                                <!-- 2. Unit Price -->
                                <div class="w-24 text-right font-mono text-xs font-semibold text-muted-foreground">
                                    {{ formatCurrency(item.unitPrice) }}
                                </div>

                                <!-- 3. Quantity Stepper -->
                                <div class="flex w-36 items-center justify-center gap-1.5">
                                    <button
                                        type="button"
                                        class="flex size-7 items-center justify-center rounded-md border border-border/80 bg-background text-foreground transition-transform hover:bg-muted active:scale-95"
                                        title="Decrease quantity"
                                        @click="updateQuantity(item.product.id, item.quantity - 1)"
                                    >
                                        <Minus class="size-3" />
                                    </button>
                                    <input
                                        :value="item.quantity"
                                        type="number"
                                        min="1"
                                        class="h-7 w-12 rounded-md border border-input bg-background text-center font-mono text-xs font-bold"
                                        @change="(e: any) => updateQuantity(item.product.id, Number(e.target.value))"
                                    />
                                    <button
                                        type="button"
                                        class="flex size-7 items-center justify-center rounded-md border border-border/80 bg-background text-foreground transition-transform hover:bg-muted active:scale-95"
                                        title="Increase quantity"
                                        @click="updateQuantity(item.product.id, item.quantity + 1)"
                                    >
                                        <Plus class="size-3" />
                                    </button>
                                </div>

                                <!-- 4. Discount -->
                                <div class="flex w-20 items-center justify-center">
                                    <button
                                        type="button"
                                        :class="[
                                            'rounded px-2 py-1 text-xs transition-colors',
                                            item.discountPercent > 0
                                                ? 'border border-amber-500/30 bg-amber-500/10 font-bold text-amber-600'
                                                : 'border border-transparent text-muted-foreground hover:border-border/60 hover:text-primary',
                                        ]"
                                        title="Set item discount %"
                                        @click="
                                            () => {
                                                const disc = prompt('Enter Item Discount %:', String(item.discountPercent));
                                                if (disc !== null) updateItemDiscount(item.product.id, Number(disc));
                                            }
                                        "
                                    >
                                        {{ item.discountPercent > 0 ? `-${item.discountPercent}%` : '% Disc' }}
                                    </button>
                                </div>

                                <!-- 5. Subtotal -->
                                <div class="w-28 text-right font-mono text-sm font-bold text-foreground">
                                    {{ formatCurrency(item.quantity * item.unitPrice * (1 - item.discountPercent / 100)) }}
                                </div>

                                <!-- 6. Remove -->
                                <div class="flex w-10 justify-end">
                                    <button
                                        type="button"
                                        class="rounded-md p-1.5 text-muted-foreground transition-colors hover:bg-rose-500/10 hover:text-rose-600"
                                        title="Remove item"
                                        @click="removeItem(item.product.id)"
                                    >
                                        <X class="size-4" />
                                    </button>
                                </div>
                            </div>

                            <!-- Mobile fallback for scanner mode -->
                            <div class="w-full space-y-1.5 md:hidden">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0 flex-1">
                                        <h5 class="truncate text-xs font-bold leading-tight text-foreground">{{ item.product.name }}</h5>
                                        <div class="mt-0.5 flex items-center gap-2 font-mono text-[11px] text-muted-foreground">
                                            <span>@ {{ formatCurrency(item.unitPrice) }}</span>
                                            <span v-if="item.discountPercent > 0" class="font-sans font-semibold text-amber-600">
                                                -{{ item.discountPercent }}% off
                                            </span>
                                        </div>
                                    </div>
                                    <div class="shrink-0 text-right font-mono text-xs font-bold text-foreground">
                                        {{ formatCurrency(item.quantity * item.unitPrice * (1 - item.discountPercent / 100)) }}
                                    </div>
                                </div>
                                <div class="flex items-center justify-between pt-0.5">
                                    <div class="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            class="flex size-7 items-center justify-center rounded-md border border-border/80 bg-background text-foreground transition-transform hover:bg-muted active:scale-95"
                                            @click="updateQuantity(item.product.id, item.quantity - 1)"
                                        >
                                            <Minus class="size-3" />
                                        </button>
                                        <input
                                            :value="item.quantity"
                                            type="number"
                                            min="1"
                                            class="h-7 w-12 rounded-md border border-input bg-background text-center font-mono text-xs font-bold"
                                            @change="(e: any) => updateQuantity(item.product.id, Number(e.target.value))"
                                        />
                                        <button
                                            type="button"
                                            class="flex size-7 items-center justify-center rounded-md border border-border/80 bg-background text-foreground transition-transform hover:bg-muted active:scale-95"
                                            @click="updateQuantity(item.product.id, item.quantity + 1)"
                                        >
                                            <Plus class="size-3" />
                                        </button>
                                    </div>
                                    <div class="flex items-center gap-1 text-[11px]">
                                        <button
                                            type="button"
                                            class="rounded border border-transparent px-2 py-1 text-xs text-muted-foreground hover:border-border/60 hover:text-primary"
                                            @click="
                                                () => {
                                                    const disc = prompt('Enter Item Discount %:', String(item.discountPercent));
                                                    if (disc !== null) updateItemDiscount(item.product.id, Number(disc));
                                                }
                                            "
                                        >
                                            % Disc
                                        </button>
                                        <button
                                            type="button"
                                            class="p-1.5 text-muted-foreground hover:text-rose-600"
                                            @click="removeItem(item.product.id)"
                                        >
                                            <X class="size-4" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- Standard / Manual Mode Layout -->
                        <template v-else>
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <h5 class="truncate text-xs font-bold leading-tight text-foreground">{{ item.product.name }}</h5>

                                    <!-- Dosage Instructions or Serial note -->
                                    <div v-if="item.product.dosage" class="text-[11px] font-medium text-teal-600 dark:text-teal-400">
                                        Dosage: {{ item.product.dosage }}
                                    </div>
                                    <div v-if="item.product.serialNumber" class="font-mono text-[10px] text-violet-600">
                                        S/N: {{ item.product.serialNumber }}
                                    </div>

                                    <div class="mt-0.5 flex items-center gap-2 font-mono text-[11px] text-muted-foreground">
                                        <span>@ {{ formatCurrency(item.unitPrice) }}</span>
                                        <span v-if="item.discountPercent > 0" class="font-sans font-semibold text-amber-600">
                                            -{{ item.discountPercent }}% off
                                        </span>
                                    </div>
                                </div>

                                <div class="shrink-0 text-right font-mono text-xs font-bold text-foreground">
                                    {{ formatCurrency(item.quantity * item.unitPrice * (1 - item.discountPercent / 100)) }}
                                </div>
                            </div>

                            <!-- Stepper & Actions -->
                            <div class="flex items-center justify-between pt-0.5">
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        class="flex size-7 items-center justify-center rounded-md border border-border/80 bg-background text-foreground transition-transform hover:bg-muted active:scale-95 sm:size-6"
                                        @click="updateQuantity(item.product.id, item.quantity - 1)"
                                    >
                                        <Minus class="size-3" />
                                    </button>
                                    <input
                                        :value="item.quantity"
                                        type="number"
                                        min="1"
                                        class="h-7 w-12 rounded-md border border-input bg-background text-center font-mono text-xs font-bold sm:h-6"
                                        @change="(e: any) => updateQuantity(item.product.id, Number(e.target.value))"
                                    />
                                    <button
                                        type="button"
                                        class="flex size-7 items-center justify-center rounded-md border border-border/80 bg-background text-foreground transition-transform hover:bg-muted active:scale-95 sm:size-6"
                                        @click="updateQuantity(item.product.id, item.quantity + 1)"
                                    >
                                        <Plus class="size-3" />
                                    </button>
                                </div>

                                <div class="flex items-center gap-1 text-[11px]">
                                    <button
                                        type="button"
                                        class="rounded border border-transparent px-2 py-1 text-xs text-muted-foreground hover:border-border/60 hover:text-primary"
                                        @click="
                                            () => {
                                                const disc = prompt('Enter Item Discount %:', String(item.discountPercent));
                                                if (disc !== null) updateItemDiscount(item.product.id, Number(disc));
                                            }
                                        "
                                    >
                                        % Disc
                                    </button>
                                    <button
                                        type="button"
                                        class="p-1.5 text-muted-foreground hover:text-rose-600"
                                        @click="removeItem(item.product.id)"
                                    >
                                        <X class="size-4" />
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div
                        v-if="items.length === 0"
                        class="flex h-full flex-col items-center justify-center py-16 text-center text-xs text-muted-foreground"
                    >
                        <ShoppingCart class="mb-2 size-10 opacity-30" />
                        <p class="text-sm font-bold text-foreground">Order Queue Empty</p>
                        <p class="mt-0.5 max-w-xs text-[11px] text-muted-foreground">{{ terms.emptyCartMessage }}</p>
                    </div>
                </div>

                <!-- Live Subtotal, VAT, Discounts, and Total Summary (Part 4 Target) -->
                <div id="pos-tour-checkout" class="relative">
                    <div class="space-y-1.5 border-t border-border/80 bg-muted/20 p-2.5 font-mono text-xs sm:space-y-2 sm:p-3.5">
                        <div class="flex items-center justify-between text-muted-foreground">
                            <span>Items Count: {{ itemsCount }} units</span>
                            <!-- Marker ④ Checkout & Pay -->
                            <button
                                v-if="isDemo"
                                type="button"
                                @click="openGuide(4)"
                                class="shadow-2xs inline-flex cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-primary/10 px-2.5 py-0.5 font-mono text-[10px] font-bold text-primary transition-all hover:bg-primary/20"
                                title="Part 4: Totals & Multi-Tender Bar (Click to inspect)"
                            >
                                <span class="relative flex size-2">
                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-primary opacity-75"></span>
                                    <span class="relative inline-flex size-2 rounded-full bg-primary"></span>
                                </span>
                                <span>④ Pay & Checkout</span>
                            </button>
                        </div>

                        <div class="flex justify-between text-muted-foreground">
                            <span>Subtotal:</span>
                            <span>{{ formatCurrency(subtotal) }}</span>
                        </div>

                        <div class="flex items-center justify-between text-muted-foreground">
                            <span class="flex items-center gap-1 font-sans">
                                Discount:
                                <button type="button" class="text-[11px] text-primary hover:underline" @click="openDiscountModal">
                                    ({{ cartDiscountPercent }}%)
                                </button>
                            </span>
                            <span class="text-amber-600">-{{ formatCurrency(discountAmount) }}</span>
                        </div>

                        <div class="flex justify-between text-muted-foreground">
                            <span>Tax / VAT:</span>
                            <span>{{ formatCurrency(taxAmount) }}</span>
                        </div>

                        <div class="flex items-baseline justify-between border-t border-border/70 pt-1.5 font-sans sm:pt-2">
                            <span class="text-xs font-bold text-foreground sm:text-sm">TOTAL PAYABLE:</span>
                            <span class="font-mono text-lg font-black text-primary sm:text-2xl">{{ formatCurrency(total) }}</span>
                        </div>
                    </div>

                    <!-- Tender Actions Area -->
                    <div class="shrink-0 space-y-1.5 border-t border-border/80 bg-card p-1.5 sm:space-y-2 sm:p-3">
                        <div class="grid grid-cols-2 gap-1.5 sm:gap-2">
                            <Button
                                variant="outline"
                                class="h-9 gap-1.5 border-emerald-600/30 bg-background text-xs font-bold text-emerald-700 hover:bg-emerald-500/10 dark:text-emerald-300 sm:h-11"
                                :disabled="items.length === 0"
                                @click="openPaymentModal('mpesa')"
                            >
                                <Smartphone class="size-3.5 text-primary sm:size-4" />
                                <span class="sm:hidden">M-Pesa</span>
                                <span class="hidden sm:inline">M-Pesa Express</span>
                            </Button>

                            <Button
                                variant="outline"
                                class="h-9 gap-1.5 border-border/80 bg-background text-xs font-bold hover:bg-muted sm:h-11"
                                :disabled="items.length === 0"
                                @click="openPaymentModal('cash')"
                            >
                                <Banknote class="size-3.5 text-amber-600 sm:size-4" />
                                <span class="sm:hidden">Cash</span>
                                <span class="hidden sm:inline">Cash Exact</span>
                            </Button>
                        </div>

                        <!-- Main Pay & Complete Button -->
                        <Button
                            size="lg"
                            class="h-10 w-full gap-2 bg-primary text-xs font-black tracking-wide text-primary-foreground shadow-md hover:bg-primary/90 sm:h-12 sm:text-sm"
                            :disabled="items.length === 0"
                            @click="openPaymentModal"
                        >
                            <CreditCard class="size-4 sm:size-5" />
                            <span>{{ terms.checkoutAction.toUpperCase() }}</span>
                        </Button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment Modal -->
        <PaymentModal
            :open="paymentModalOpen"
            :preferred-method="preferredPaymentMethod"
            :total-amount="total"
            :customer="customer"
            @update:open="(v) => (paymentModalOpen = v)"
            @complete="handlePaymentComplete"
        />

        <!-- Receipt Print Modal -->
        <ReceiptModal
            :open="receiptModalOpen"
            :sale="activeReceipt"
            :kra-pin="currentTenant.kraPin"
            :phone="currentTenant.phone"
            :address="currentTenant.address"
            :auto-print="autoPrintReceipt"
            @update:open="(v) => (receiptModalOpen = v)"
        />

        <!-- Held Sales Drawer -->
        <HoldSalesDrawer
            :open="holdDrawerOpen"
            :held-sales="heldSales"
            @update:open="(v) => (holdDrawerOpen = v)"
            @resume="handleResumeHeld"
            @delete="handleDeleteHeld"
        />

        <!-- Hold Note Prompt Modal -->
        <Dialog :open="holdNoteModalOpen" spinnerText="Preparing Hold Order..." @update:open="(v) => (holdNoteModalOpen = v)">
            <DialogContent class="w-[95vw] sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold">{{ terms.holdOrderAction }}</DialogTitle>
                </DialogHeader>
                <div class="space-y-2 py-2">
                    <Label class="text-xs">Optional Reference Note (e.g., Table 4, Waiting for Doctor verification, Driver dispatch)</Label>
                    <Input v-model="holdNoteText" placeholder="Enter note..." class="text-xs" />
                </div>
                <DialogFooter class="flex-row justify-end gap-2">
                    <Button variant="ghost" size="sm" @click="holdNoteModalOpen = false">Cancel</Button>
                    <Button size="sm" class="bg-primary" @click="confirmHoldSale">{{ terms.holdOrderAction }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Cart Discount Modal -->
        <Dialog :open="discountModalOpen" spinnerText="Opening Order Discount..." @update:open="(v) => (discountModalOpen = v)">
            <DialogContent class="w-[95vw] sm:max-w-xs">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold">Apply Order Discount</DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2">
                    <Label class="text-xs">Discount Percentage (%)</Label>
                    <Input v-model.number="discountInput" type="number" min="0" max="100" class="font-mono text-lg font-bold" />
                </div>
                <DialogFooter>
                    <Button size="sm" class="w-full bg-primary" @click="applyCartDiscount">Apply Discount</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Quick Create Customer Modal -->
        <Dialog :open="newCustomerModalOpen" spinnerText="Opening Customer Registration..." @update:open="(v) => (newCustomerModalOpen = v)">
            <DialogContent class="max-h-[90vh] w-[95vw] overflow-y-auto sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold">New {{ terms.clientLabel }} Account</DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2 text-xs">
                    <div>
                        <Label class="text-xs">{{ terms.clientLabel }} Name</Label>
                        <Input v-model="newCustName" :placeholder="terms.clientPlaceholder" class="mt-1 text-xs" />
                    </div>
                    <div>
                        <Label class="text-xs">Phone Number (M-Pesa / SMS)</Label>
                        <Input v-model="newCustPhone" placeholder="07XX XXX XXX" class="mt-1 font-mono text-xs" />
                    </div>
                    <div>
                        <Label class="text-xs">Account Tier / Group</Label>
                        <select v-model="newCustGroup" class="mt-1 h-9 w-full rounded-md border border-input bg-background px-3 text-xs">
                            <option value="Retail">Standard Retail</option>
                            <option value="Wholesale">Wholesale / Trade</option>
                            <option value="VIP">VIP Account</option>
                            <option value="Corporate">Corporate / Credit</option>
                        </select>
                    </div>
                    <div v-if="terms.showDimensionsAndSite">
                        <Label class="text-xs">Job Site / Delivery Address</Label>
                        <Input v-model="newCustExtra" placeholder="e.g. Westlands Tower Plot 4" class="mt-1 text-xs" />
                    </div>
                    <div v-else-if="terms.showPrescriptions">
                        <Label class="text-xs">Insurance Policy / Member No.</Label>
                        <Input v-model="newCustExtra" placeholder="e.g. JUB-908129" class="mt-1 text-xs" />
                    </div>
                </div>
                <DialogFooter class="flex-row justify-end gap-2">
                    <Button variant="ghost" size="sm" @click="newCustomerModalOpen = false">Cancel</Button>
                    <Button size="sm" class="bg-primary" @click="handleCreateCustomer">Register & Select</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Quick Add Product Modal (When scanned barcode is not found in catalog) -->
        <Dialog :open="quickAddModalOpen" spinnerText="Opening Quick Product Entry..." @update:open="(v) => (quickAddModalOpen = v)">
            <DialogContent class="w-[95vw] sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-base font-bold">
                        <Plus class="size-4 text-primary" />
                        <span>Quick Add New Product</span>
                    </DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2 text-xs">
                    <div>
                        <Label class="text-xs">Product Name *</Label>
                        <Input v-model="quickAddName" placeholder="e.g. Brookside Whole Milk 500ml" class="mt-1 text-xs" autofocus />
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <Label class="text-xs">Barcode</Label>
                            <Input v-model="quickAddBarcode" placeholder="Barcode" class="mt-1 font-mono text-xs" />
                        </div>
                        <div>
                            <Label class="text-xs">Category</Label>
                            <select
                                v-model="quickAddCategory"
                                class="mt-1 h-9 w-full rounded-md border border-input bg-background px-2.5 text-xs font-semibold"
                            >
                                <option v-for="cat in categories.filter((c) => c !== 'All')" :key="cat" :value="cat">
                                    {{ cat }}
                                </option>
                                <option value="General">General</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <Label class="text-xs">Selling Price (KES) *</Label>
                            <Input v-model="quickAddPrice" type="number" step="0.5" placeholder="0.00" class="mt-1 font-mono text-xs font-bold" />
                        </div>
                        <div>
                            <Label class="text-xs">Cost Price (KES)</Label>
                            <Input v-model="quickAddCost" type="number" step="0.5" placeholder="0.00" class="mt-1 font-mono text-xs" />
                        </div>
                    </div>
                    <div>
                        <Label class="text-xs">Initial Stock Quantity</Label>
                        <Input v-model.number="quickAddStock" type="number" placeholder="20" class="mt-1 font-mono text-xs" />
                    </div>
                </div>
                <DialogFooter class="flex-row justify-end gap-2">
                    <Button variant="ghost" size="sm" @click="quickAddModalOpen = false">Cancel</Button>
                    <Button size="sm" class="bg-primary" @click="handleSaveQuickProduct">Save & Add to Cart</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Mobile Camera Barcode Scanner Modal -->
        <CameraScannerModal :open="cameraScannerOpen" @update:open="(v) => (cameraScannerOpen = v)" @scan="handleCameraScan" />

        <!-- Fullscreen Interactive Page Spotlight Guide & Section Walkthrough -->
        <PosGuideOverlay
            v-if="isDemo"
            :open="guideOverlayOpen"
            :current-step="guideCurrentStep"
            @update:open="(v) => (guideOverlayOpen = v)"
            @update:current-step="(s) => (guideCurrentStep = s)"
            @action="handleGuideAction"
            @switch-tab="handleGuideTabSwitch"
        />
    </PosLayout>
</template>
