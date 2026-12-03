-- Run this script in the Supabase SQL Editor.
-- Local IDs are preserved and scoped by tenant_id to avoid cross-tenant collisions.
-- Sale items are currently included inside sales.items; no stock-adjustment
-- records are currently produced by the application sync outbox.

CREATE TABLE IF NOT EXISTS public.branches (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    name TEXT,
    code TEXT,
    type TEXT,
    location TEXT,
    phone TEXT,
    manager TEXT,
    operating_hours TEXT,
    wifi_ssid TEXT,
    is_main BOOLEAN,
    status TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.products (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    name TEXT,
    sku TEXT,
    barcode TEXT,
    category TEXT,
    cost_price NUMERIC(12, 2),
    selling_price NUMERIC(12, 2),
    stock_quantity INTEGER,
    reorder_level INTEGER,
    unit TEXT,
    branch_id BIGINT,
    status TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.sales (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    branch_id BIGINT,
    user_id BIGINT,
    receipt_number TEXT,
    subtotal NUMERIC(12, 2),
    tax_amount NUMERIC(12, 2),
    discount_amount NUMERIC(12, 2),
    total NUMERIC(12, 2),
    profit NUMERIC(12, 2),
    payment_method TEXT,
    payment_status TEXT,
    mpesa_code TEXT,
    customer_name TEXT,
    items JSONB,
    status TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id),
    UNIQUE (tenant_id, receipt_number)
);

CREATE TABLE IF NOT EXISTS public.sale_items (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    sale_id BIGINT,
    product_id BIGINT,
    product_name TEXT,
    quantity INTEGER,
    unit_price NUMERIC(12, 2),
    cost_price NUMERIC(12, 2),
    total NUMERIC(12, 2),
    created_at TIMESTAMPTZ,
    updated_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.expenses (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    user_id BIGINT,
    title TEXT,
    category TEXT,
    amount NUMERIC(12, 2),
    date DATE,
    payment_method TEXT,
    branch_id BIGINT,
    description TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.customers (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    name TEXT,
    phone TEXT,
    email TEXT,
    "group" TEXT,
    credit_limit NUMERIC(12, 2),
    current_balance NUMERIC(12, 2),
    status TEXT,
    notes TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.suppliers (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    name TEXT,
    contact_person TEXT,
    phone TEXT,
    email TEXT,
    address TEXT,
    notes TEXT,
    credit_terms TEXT,
    tax_pin TEXT,
    website TEXT,
    total_purchases NUMERIC(12, 2),
    outstanding_balance NUMERIC(12, 2),
    status TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.purchases (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    user_id BIGINT,
    supplier_id BIGINT,
    branch_id BIGINT,
    document_type TEXT,
    po_number TEXT,
    lpo_number TEXT,
    order_date DATE,
    expected_date DATE,
    items_description TEXT,
    total_amount NUMERIC(12, 2),
    paid_amount NUMERIC(12, 2),
    payment_status TEXT,
    status TEXT,
    notes TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.purchase_invoices (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    supplier_id BIGINT,
    invoice_number TEXT,
    cu_invoice_number TEXT,
    cu_serial_number TEXT,
    invoice_date DATE,
    tax_pin TEXT,
    seller_name TEXT,
    buyer_name TEXT,
    currency TEXT,
    subtotal NUMERIC(12, 2),
    tax_amount NUMERIC(12, 2),
    total_amount NUMERIC(12, 2),
    verification_status TEXT,
    import_source TEXT,
    status TEXT,
    verified_by_user_id BIGINT,
    verified_at TIMESTAMPTZ,
    notes TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.product_categories (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    name TEXT,
    slug TEXT,
    description TEXT,
    color TEXT,
    icon TEXT,
    default_unit TEXT,
    default_tax_rate NUMERIC(5, 2),
    is_active BOOLEAN,
    sort_order INTEGER,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.sale_returns (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    sale_id BIGINT,
    sale_item_id BIGINT,
    product_id BIGINT,
    user_id BIGINT,
    return_number TEXT,
    customer_name TEXT,
    product_name TEXT,
    quantity INTEGER,
    unit_price NUMERIC(12, 2),
    refund_amount NUMERIC(12, 2),
    refund_method TEXT,
    reason TEXT,
    restock BOOLEAN,
    status TEXT,
    notes TEXT,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.users (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    name TEXT,
    email TEXT,
    role TEXT,
    phone TEXT,
    status TEXT,
    is_super_admin BOOLEAN,
    created_at TIMESTAMPTZ,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE TABLE IF NOT EXISTS public.tenant_settings (
    id BIGINT NOT NULL,
    tenant_id BIGINT NOT NULL,
    name TEXT,
    kra_pin TEXT,
    email TEXT,
    phone TEXT,
    address TEXT,
    business_type TEXT,
    settings JSONB,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tenant_id, id)
);

CREATE INDEX IF NOT EXISTS idx_sales_tenant_created
    ON public.sales (tenant_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_products_tenant_barcode
    ON public.products (tenant_id, barcode);

ALTER TABLE public.branches ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.products ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.sales ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.sale_items ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.expenses ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.customers ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.suppliers ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.purchases ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.purchase_invoices ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.product_categories ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.sale_returns ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.users ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.tenant_settings ENABLE ROW LEVEL SECURITY;
