<?php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
echo json_encode([
  'tenants' => \App\Models\Tenant::all()->map(fn($t)=>['id'=>$t->id,'tenant_id'=>$t->tenant_id,'business_name'=>$t->business_name])->values(),
  'outlets' => \App\Models\Outlet::all()->map(fn($o)=>['id'=>$o->id,'outlet_id'=>$o->outlet_id,'tenant_id'=>$o->tenant_id,'outlet_name'=>$o->outlet_name])->values(),
  'cashiers' => \App\Models\Cashier::all()->map(fn($c)=>['id'=>$c->id,'tenant_id'=>$c->tenant_id,'outlet_id'=>$c->outlet_id,'name'=>$c->name,'email'=>$c->email])->values(),
  'products_count' => \App\Models\Product::count(),
], JSON_PRETTY_PRINT);
