<?php

/**
 * Sumber harga & fitur paket MantaPOS.
 * Harga bulanan mengikuti landing page; harga tahunan = harga bulanan x 12.
 */
return [
    'trial_days' => 14,

    'plans' => [
        'starter' => [
            'name' => 'Starter',
            'price_monthly' => 109000,
            'description' => 'Ideal untuk usaha rintisan, gerai tunggal UMKM, kedai kopi, dan booth jualan.',
            'outlets' => '1 Outlet / Cabang Aktif',
            'features' => [
                '1 Outlet / Cabang Aktif',
                '2 Akun Kasir Aktif',
                'Transaksi Kasir Tanpa Batas',
                'Cetak Struk Thermal & Struk WA',
                'Laporan Rekap Penjualan Harian',
                'Integrasi QRIS Dinamis & Tunai',
                'Cloud Backup Otomatis 24/7',
            ],
        ],
        'business' => [
            'name' => 'Business',
            'price_monthly' => 149000,
            'description' => 'Pilihan paling favorit untuk cafe, resto, butik, dan toko ritel yang mulai berkembang.',
            'outlets' => 'Hingga 2 Outlet / Cabang',
            'features' => [
                'Semua fitur di paket Starter',
                'Hingga 2 Outlet / Cabang',
                '5 Akun Kasir & Supervisor',
                'Business Intelligence: Heatmap Jam Sibuk',
                'Manajemen Bahan Baku & Resep Otomatis',
                'Peringatan Stok Kritis & Notifikasi WA',
                'Audit Kas & Multi-Shift Kasir',
                'Customer Support Prioritas via WhatsApp',
            ],
        ],
        'professional' => [
            'name' => 'Professional',
            'price_monthly' => 249000,
            'description' => 'Untuk bisnis dengan multi-cabang yang membutuhkan analitik prediktif dan retensi pelanggan.',
            'outlets' => 'Hingga 5 Outlet / Cabang',
            'features' => [
                'Semua fitur di paket Business',
                'Hingga 5 Outlet / Cabang',
                '15 Akun Kasir & Manajer Wilayah',
                'Full AI Forecasting (Prediksi Bahan & Omzet)',
                'Analisis Keranjang & Kombo Menu Cerdas',
                'CRM & Program Poin Loyalitas Pelanggan',
                'Mutasi Stok Antar-Cabang & Surat Jalan',
                'Akses API & Export Excel/PDF Lengkap',
            ],
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'price_monthly' => 349000,
            'description' => 'Kekuatan penuh untuk jaringan waralaba, franchise, dan ritel skala besar modern.',
            'outlets' => 'Outlet & Akun Kasir Tanpa Batas',
            'features' => [
                'Semua fitur di paket Professional',
                'Outlet & Akun Kasir Tanpa Batas',
                'Custom Business Intelligence Dashboard',
                'Dedicated Account Manager Khusus',
                'Multi-Warehouse (Gudang Induk Terpusat)',
                'SLA Uptime 99.99% & Onboarding Khusus',
                'Integrasi ERP & Sistem Akuntansi Internal',
                'Dukungan Teknis VIP 24/7 Respons Kilat',
            ],
        ],
    ],
];
