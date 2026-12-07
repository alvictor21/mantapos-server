<?php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
$products = \App\Models\Product::all()->map(fn($p)=>[
  'id'=>$p->id,'outlet_id'=>$p->outlet_id,'product_id'=>$p->product_id,'name'=>$p->product_name,
  'category'=>$p->category,'stock'=>$p->stock,'cogs'=>$p->cogs,'price'=>$p->price,'status'=>$p->status,'img'=>$p->gambar_produk
])->values();
echo json_encode($products, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
