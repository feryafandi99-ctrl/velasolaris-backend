<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    private const PANEL_UNIT_PRICE = 3500000;

    private const INVERTER_TIERS = [
        '6300' => [
            'name' => 'Inverter Growatt 6300 VA',
            'price' => 18500000,
        ],
        '8300' => [
            'name' => 'Inverter Growatt 8300 VA',
            'price' => 26500000,
        ],
    ];

    private const BATTERY_TIERS = [
        '100ah' => [
            'name' => 'Battery Storage LiFePO4 51.2V 100Ah',
            'price' => 24500000,
        ],
        '200ah' => [
            'name' => 'Battery Storage LiFePO4 51.2V 200Ah',
            'price' => 35000000,
        ],
        '280ah' => [
            'name' => 'Battery Storage LiFePO4 51.2V 280Ah',
            'price' => 42000000,
        ],
    ];

    private const CATALOG_COMPONENTS = [
        'modul-panel-surya' => [
            'name' => 'Modul Panel Surya',
            'default' => '650wp',
            'variants' => [
                '100wp' => ['label' => '100Wp (18V DC)', 'price' => 650000],
                '300wp' => ['label' => '300Wp (32V DC)', 'price' => 1650000],
                '450wp' => ['label' => '450Wp (38V DC)', 'price' => 2450000],
                '650wp' => ['label' => '650Wp Tier 1 (42V DC)', 'price' => 3500000],
            ],
        ],
        'solar-inverter' => [
            'name' => 'Solar Inverter',
            'default' => '6300va',
            'variants' => [
                '3000va' => ['label' => 'Hybrid 3000 VA (1 Phase)', 'price' => 9500000],
                '6300va' => ['label' => 'Growatt 6300 VA (1 Phase)', 'price' => 18500000],
                '8300va' => ['label' => 'Growatt 8300 VA (1 Phase)', 'price' => 26500000],
                '10kw-3p' => ['label' => 'Hybrid 10 kW (3 Phase)', 'price' => 34000000],
            ],
        ],
        'solar-charge-controller' => [
            'name' => 'Solar Charge Controller',
            'default' => 'mppt-60a',
            'variants' => [
                'pwm-20a' => ['label' => 'PWM 20A (12V/24V)', 'price' => 450000],
                'mppt-40a' => ['label' => 'MPPT 40A (12V/24V)', 'price' => 1650000],
                'mppt-60a' => ['label' => 'MPPT 60A (12V/24V/48V)', 'price' => 2450000],
                'mppt-100a' => ['label' => 'MPPT 100A (48V Heavy)', 'price' => 3950000],
            ],
        ],
        'baterai-penyimpanan' => [
            'name' => 'Baterai Penyimpanan',
            'default' => 'lfp-100ah',
            'variants' => [
                'vrla-100ah' => ['label' => 'VRLA 12V 100Ah (1.2 kWh)', 'price' => 2650000],
                'lfp-100ah' => ['label' => 'LiFePO4 51.2V 100Ah (5.12 kWh)', 'price' => 24500000],
                'lfp-200ah' => ['label' => 'LiFePO4 51.2V 200Ah (10.24 kWh)', 'price' => 35000000],
                'lfp-280ah' => ['label' => 'LiFePO4 51.2V 280Ah (14.34 kWh)', 'price' => 42000000],
            ],
        ],
        'mcb-dc' => [
            'name' => 'MCB DC Circuit Breaker',
            'default' => '2p-32a',
            'variants' => [
                '2p-16a' => ['label' => '2P 16A (500V DC)', 'price' => 135000],
                '2p-32a' => ['label' => '2P 32A (500V DC)', 'price' => 155000],
                '2p-63a' => ['label' => '2P 63A (500V DC)', 'price' => 185000],
                '4p-125a' => ['label' => '4P 125A (1000V DC)', 'price' => 360000],
            ],
        ],
        'spd-dc-ac' => [
            'name' => 'SPD DC & AC Anti Petir',
            'default' => 'dc-1000v',
            'variants' => [
                'ac-275v' => ['label' => 'SPD AC 275V (2P)', 'price' => 265000],
                'dc-600v' => ['label' => 'SPD DC 600V (2P)', 'price' => 295000],
                'dc-1000v' => ['label' => 'SPD DC 1000V (3P)', 'price' => 385000],
            ],
        ],
        'dc-fuse-holder' => [
            'name' => 'DC Fuse & Fuse Holder gPV',
            'default' => '15a-set',
            'variants' => [
                '15a-pcs' => ['label' => 'Cartridge 15A 1000V (Pcs)', 'price' => 35000],
                '15a-set' => ['label' => 'Set Holder + Fuse 15A', 'price' => 85000],
                '30a-set' => ['label' => 'Set Holder + Fuse 30A', 'price' => 115000],
            ],
        ],
        'dc-isolator-switch' => [
            'name' => 'DC Isolator Switch IP66',
            'default' => '4p-32a',
            'variants' => [
                '2p-32a' => ['label' => '2 Pole 32A (1000V DC)', 'price' => 385000],
                '4p-32a' => ['label' => '4 Pole 32A (1200V DC)', 'price' => 465000],
                '4p-63a' => ['label' => '4 Pole 63A (Pre-wired MC4)', 'price' => 640000],
            ],
        ],
        'rccb-rcbo-grounding' => [
            'name' => 'RCCB / RCBO AC & Grounding',
            'default' => 'type-b-63a',
            'variants' => [
                'type-a-32a' => ['label' => 'RCCB Type A 2P 32A', 'price' => 320000],
                'type-b-63a' => ['label' => 'RCCB Type B 4P 63A', 'price' => 780000],
                'set-grounding' => ['label' => 'Set RCBO 40A + Grounding', 'price' => 950000],
            ],
        ],
        'kabel-surya-dc' => [
            'name' => 'Kabel Surya DC (PV1-F)',
            'default' => '6mm-meter',
            'variants' => [
                '4mm-meter' => ['label' => '4 mm² (Per Meter)', 'price' => 18000],
                '6mm-meter' => ['label' => '6 mm² (Per Meter)', 'price' => 26000],
                '10mm-meter' => ['label' => '10 mm² (Per Meter)', 'price' => 42000],
                '6mm-roll' => ['label' => '6 mm² (Roll 100 Meter)', 'price' => 2350000],
            ],
        ],
        'konektor-mc4' => [
            'name' => 'Konektor MC4 Waterproof',
            'default' => 'pair-1',
            'variants' => [
                'pair-1' => ['label' => 'MC4 Standard (1 Pasang)', 'price' => 24000],
                'pack-10' => ['label' => 'MC4 Standard (Pack 10 Pasang)', 'price' => 210000],
                'y-branch' => ['label' => 'MC4 Y-Branch 2-to-1 (Pair)', 'price' => 95000],
            ],
        ],
        'pv-combiner-box' => [
            'name' => 'PV Combiner Box IP65',
            'default' => '4-in-1',
            'variants' => [
                '2-in-1' => ['label' => '2-in-1 String (500V DC)', 'price' => 1250000],
                '4-in-1' => ['label' => '4-in-1 String (1000V DC)', 'price' => 1950000],
                '6-in-1' => ['label' => '6-in-1 String (1000V Besi)', 'price' => 2850000],
            ],
        ],
        'mounting-rail-aluminium' => [
            'name' => 'Mounting Rail Aluminium',
            'default' => '2-2m',
            'variants' => [
                '2-1m' => ['label' => 'Rel 2.1 Meter', 'price' => 195000],
                '2-2m' => ['label' => 'Rel 2.2 Meter + Splice', 'price' => 215000],
                '4-2m' => ['label' => 'Rel 4.2 Meter Heavy Duty', 'price' => 380000],
            ],
        ],
        'mid-end-clamp' => [
            'name' => 'Mid Clamp & End Clamp',
            'default' => 'set-4pcs',
            'variants' => [
                'mid-pcs' => ['label' => 'Mid Clamp 30–40mm (Per Pcs)', 'price' => 22000],
                'end-pcs' => ['label' => 'End Clamp 30–40mm (Per Pcs)', 'price' => 22000],
                'set-4pcs' => ['label' => 'Paket Set 4 Pcs Clamp', 'price' => 82000],
            ],
        ],
        'roof-hook-l-foot' => [
            'name' => 'Roof Hook & L-Foot Atap',
            'default' => 'l-foot',
            'variants' => [
                'l-foot' => ['label' => 'L-Foot Atap Spandek + EPDM', 'price' => 45000],
                'standing-seam' => ['label' => 'Klip Standing Seam Metal', 'price' => 75000],
                'tile-hook' => ['label' => 'Tile Hook Atap Genteng SUS304', 'price' => 85000],
            ],
        ],
        'data-logger-dongle' => [
            'name' => 'Data Logger Dongle',
            'default' => 'wifi',
            'variants' => [
                'wifi' => ['label' => 'Dongle WiFi 2.4GHz', 'price' => 650000],
                'lan' => ['label' => 'Dongle LAN Ethernet', 'price' => 820000],
                '4g' => ['label' => 'Dongle 4G Cellular', 'price' => 1350000],
            ],
        ],
        'smart-energy-meter' => [
            'name' => 'Smart Energy Meter & CT Sensor',
            'default' => '1p-100a',
            'variants' => [
                '1p-100a' => ['label' => '1 Phase (230V) • CT 100A', 'price' => 1450000],
                '3p-200a' => ['label' => '3 Phase (400V) • CT 200A', 'price' => 2350000],
                '3p-400a' => ['label' => '3 Phase (400V) • CT 400A', 'price' => 2950000],
            ],
        ],
    ];

    private function resolveBaseTiersFromProduct(Product $product): array
    {
        $specs = $product->specifications ?? [];
        $inverterText = strtolower((string) ($specs['inverter'] ?? ''));
        $batteryText = strtolower((string) ($specs['baterai'] ?? ''));

        $inverterTier = str_contains($inverterText, '8300') || str_contains($inverterText, '8 kw') || str_contains($inverterText, '10 kw')
            ? '8300'
            : '6300';

        $batteryTier = '100ah';
        if (str_contains($batteryText, '280ah') || str_contains($batteryText, '300ah')) {
            $batteryTier = '280ah';
        } elseif (str_contains($batteryText, '200ah')) {
            $batteryTier = '200ah';
        }

        return [
            'inverter_tier' => $inverterTier,
            'battery_tier' => $batteryTier,
        ];
    }

    private function buildCustomOrderItems(array $config, int $orderQty = 1): array
    {
        if (!empty($config['component_slug'])) {
            $slug = (string) $config['component_slug'];
            $noteText = trim((string) ($config['note'] ?? ''));

            $sqlComponent = Product::where('slug', $slug)
                ->where('product_type', 'component')
                ->lockForUpdate()
                ->first();

            if ($sqlComponent) {
                if ($sqlComponent->stock < $orderQty) {
                    throw ValidationException::withMessages([
                        'stock' => 'Stok komponen ' . $sqlComponent->name . ' tidak mencukupi.',
                    ]);
                }

                $specs = $sqlComponent->specifications ?? [];
                $variantsList = is_array($specs['variants'] ?? null)
                    ? $specs['variants']
                    : [];
                $variantKey = (string) (
                    $config['variant_key']
                    ?? ($specs['default_variant_key'] ?? '')
                );

                $chosenVariant = null;
                foreach ($variantsList as $candidate) {
                    if (($candidate['key'] ?? '') === $variantKey) {
                        $chosenVariant = $candidate;
                        break;
                    }
                }

                if (!$chosenVariant && count($variantsList) > 0) {
                    throw ValidationException::withMessages([
                        'custom_items' => 'Varian komponen tidak valid.',
                    ]);
                }

                $price = $chosenVariant
                    ? (float) ($chosenVariant['price'] ?? $sqlComponent->price)
                    : (float) $sqlComponent->price;
                $displayName = (string) ($specs['short_name'] ?? $sqlComponent->name);
                $variantLabel = (string) ($chosenVariant['label'] ?? '');

                $productName = $variantLabel !== ''
                    ? "{$displayName} ({$variantLabel})"
                    : $displayName;
                if ($noteText !== '') {
                    $productName .= " — {$noteText}";
                }

                return [
                    [
                        'product_id' => $sqlComponent->product_id,
                        'product_name' => $productName,
                        'price' => $price,
                        'quantity' => $orderQty,
                        'subtotal' => $price * $orderQty,
                        'decrement_stock' => true,
                    ],
                ];
            }

            $catalogEntry = self::CATALOG_COMPONENTS[$slug] ?? null;
            if (!$catalogEntry) {
                throw ValidationException::withMessages([
                    'custom_items' => 'Komponen tidak ditemukan di katalog.',
                ]);
            }

            $variantKey = (string) ($config['variant_key'] ?? $catalogEntry['default']);
            $variant = $catalogEntry['variants'][$variantKey] ?? null;
            if (!$variant) {
                throw ValidationException::withMessages([
                    'custom_items' => 'Varian komponen tidak valid.',
                ]);
            }

            $price = (float) $variant['price'];
            $productName = "{$catalogEntry['name']} ({$variant['label']})"
                . ($noteText !== '' ? " — {$noteText}" : '');

            return [
                [
                    'product_id' => null,
                    'product_name' => $productName,
                    'price' => $price,
                    'quantity' => $orderQty,
                    'subtotal' => $price * $orderQty,
                    'decrement_stock' => false,
                ],
            ];
        }

        $qtyPanel = max(0, (int) ($config['solar_panel'] ?? 0));
        $qtyInverter = max(0, (int) ($config['inverter'] ?? 0));
        $qtyBattery = max(0, (int) ($config['battery'] ?? 0));

        if (($qtyPanel + $qtyInverter + $qtyBattery) <= 0) {
            throw ValidationException::withMessages([
                'custom_components' => 'Pilih minimal 1 komponen untuk melanjutkan checkout.',
            ]);
        }

        $baseProductId = $config['base_product_id'] ?? null;
        $requestedType = $config['purchase_type'] ?? 'package';
        $product = $baseProductId
            ? Product::where('product_id', $baseProductId)->lockForUpdate()->firstOrFail()
            : null;

        $baseTiers = $product
            ? $this->resolveBaseTiersFromProduct($product)
            : ['inverter_tier' => '6300', 'battery_tier' => '100ah'];

        $chosenInverterTierKey = $config['inverter_tier'] ?? $baseTiers['inverter_tier'];
        $chosenBatteryTierKey = $config['battery_tier'] ?? $baseTiers['battery_tier'];

        $chosenInverter = self::INVERTER_TIERS[$chosenInverterTierKey];
        $chosenBattery = self::BATTERY_TIERS[$chosenBatteryTierKey];

        $isComponentMode =
            !$product ||
            $requestedType === 'component' ||
            $qtyPanel === 0 ||
            $qtyInverter === 0;

        $items = [];

        if ($isComponentMode) {
            $lineCandidates = [
                [
                    'name' => 'Monocrystalline Solar Panel 650W',
                    'qty' => $qtyPanel * $orderQty,
                    'price' => self::PANEL_UNIT_PRICE,
                ],
                [
                    'name' => $chosenInverter['name'],
                    'qty' => $qtyInverter * $orderQty,
                    'price' => $chosenInverter['price'],
                ],
                [
                    'name' => $chosenBattery['name'],
                    'qty' => $qtyBattery * $orderQty,
                    'price' => $chosenBattery['price'],
                ],
            ];

            foreach ($lineCandidates as $line) {
                if ($line['qty'] <= 0) {
                    continue;
                }
                $price = (float) $line['price'];
                $items[] = [
                    'product_id' => null,
                    'product_name' => $line['name'],
                    'price' => $price,
                    'quantity' => $line['qty'],
                    'subtotal' => $price * $line['qty'],
                    'decrement_stock' => false,
                ];
            }

            return $items;
        }

        $specs = $product->specifications ?? [];
        $basePanel = (int) ($specs['jumlah_panel'] ?? 4);
        $baseInverter = (int) ($specs['jumlah_inverter'] ?? 1);
        $baseBattery = (int) ($specs['jumlah_baterai'] ?? 1);

        $baseInverterPrice = self::INVERTER_TIERS[$baseTiers['inverter_tier']]['price'];
        $baseBatteryPrice = self::BATTERY_TIERS[$baseTiers['battery_tier']]['price'];

        $deltaPanel = ($qtyPanel - $basePanel) * self::PANEL_UNIT_PRICE;
        $deltaInverter = ($qtyInverter * $chosenInverter['price']) - ($baseInverter * $baseInverterPrice);
        $deltaBattery = ($qtyBattery * $chosenBattery['price']) - ($baseBattery * $baseBatteryPrice);

        $finalPrice = max(0, (float) $product->price + $deltaPanel + $deltaInverter + $deltaBattery);

        $isCustomized =
            $qtyPanel !== $basePanel ||
            $qtyInverter !== $baseInverter ||
            $qtyBattery !== $baseBattery ||
            $chosenInverterTierKey !== $baseTiers['inverter_tier'] ||
            $chosenBatteryTierKey !== $baseTiers['battery_tier'];

        if (!$isCustomized && $product->stock < $orderQty) {
            throw ValidationException::withMessages([
                'stock' => 'Stok produk ' . $product->name . ' tidak mencukupi.',
            ]);
        }

        $itemName = $isCustomized
            ? "{$product->name} (Custom: {$qtyPanel} Panel, {$qtyInverter}× {$chosenInverterTierKey} VA, {$qtyBattery}× {$chosenBatteryTierKey})"
            : $product->name;

        $items[] = [
            'product_id' => $product->product_id,
            'product_name' => $itemName,
            'price' => $finalPrice,
            'quantity' => $orderQty,
            'subtotal' => $finalPrice * $orderQty,
            'decrement_stock' => !$isCustomized,
        ];

        return $items;
    }

    // Customer melakukan checkout
    public function checkout(Request $request)
    {
        if ($request->user()?->role === 'admin') {
            return response()->json([
                'message' => 'Akun Admin hanya dapat melihat produk dan mengelola pesanan, tidak dapat melakukan pembelian.',
            ], 403);
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|max:150',
            'phone' => 'required|string|max:30',
            'address' => 'required|string',
            'city' => 'required|string|max:100',
            'province' => 'required|string|max:100',
            'postal_code' => 'required|string|max:20',
            'payment_method' => 'nullable|string|max:50',
            'shipping_courier' => 'nullable|in:jne_reg,jnt_exp,sicepat_kargo,velasolaris_cargo,pickup_store',
            'notes' => 'nullable|string',
            'direct_checkout' => 'nullable|boolean',
            'base_product_id' => 'nullable|integer|exists:products,product_id',
            'custom_components' => 'nullable|array',
            'custom_components.purchase_type' => 'nullable|in:package,component',
            'custom_components.solar_panel' => 'nullable|integer|min:0|max:30',
            'custom_components.inverter' => 'nullable|integer|min:0|max:10',
            'custom_components.battery' => 'nullable|integer|min:0|max:20',
            'custom_components.inverter_tier' => 'nullable|in:6300,8300',
            'custom_components.battery_tier' => 'nullable|in:100ah,200ah,280ah',
            'custom_items' => 'nullable|array',
            'custom_items.*.item_kind' => 'nullable|in:catalog_component,legacy_custom',
            'custom_items.*.component_slug' => 'nullable|string|max:80',
            'custom_items.*.variant_key' => 'nullable|string|max:50',
            'custom_items.*.note' => 'nullable|string|max:200',
            'custom_items.*.base_product_id' => 'nullable|integer|exists:products,product_id',
            'custom_items.*.purchase_type' => 'nullable|in:package,component',
            'custom_items.*.solar_panel' => 'nullable|integer|min:0|max:30',
            'custom_items.*.inverter' => 'nullable|integer|min:0|max:10',
            'custom_items.*.battery' => 'nullable|integer|min:0|max:20',
            'custom_items.*.inverter_tier' => 'nullable|in:6300,8300',
            'custom_items.*.battery_tier' => 'nullable|in:100ah,200ah,280ah',
            'custom_items.*.quantity' => 'nullable|integer|min:1|max:500',
        ]);

        $order = DB::transaction(function () use ($request, $validated) {
            $directCheckout = (bool) ($validated['direct_checkout'] ?? false);
            $customItemsInput = $validated['custom_items'] ?? [];
            $customComponents = $validated['custom_components'] ?? null;
            $baseProductId = $validated['base_product_id'] ?? null;

            $subtotal = 0;
            $orderItemsData = [];

            $cart = null;
            if (!$directCheckout) {
                $cart = Cart::where('user_id', $request->user()->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();

                if ($cart) {
                    $cartItems = CartItem::where('cart_id', $cart->cart_id)
                        ->lockForUpdate()
                        ->get();

                    foreach ($cartItems as $cartItem) {
                        $product = Product::where(
                            'product_id',
                            $cartItem->product_id
                        )
                        ->lockForUpdate()
                        ->first();

                        if (!$product) {
                            throw ValidationException::withMessages([
                                'product' => 'Produk tidak ditemukan.',
                            ]);
                        }

                        if ($product->stock < $cartItem->quantity) {
                            throw ValidationException::withMessages([
                                'stock' => 'Stok produk ' . $product->name .
                                    ' tidak mencukupi.',
                            ]);
                        }

                        $price = (float) $product->price;
                        $quantity = (int) $cartItem->quantity;
                        $itemSubtotal = $price * $quantity;

                        $subtotal += $itemSubtotal;

                        $orderItemsData[] = [
                            'product_id' => $product->product_id,
                            'product_name' => $product->name,
                            'price' => $price,
                            'quantity' => $quantity,
                            'subtotal' => $itemSubtotal,
                            'decrement_stock' => true,
                        ];
                    }
                }
            }

            if (is_array($customComponents)) {
                $built = $this->buildCustomOrderItems(
                    array_merge($customComponents, [
                        'base_product_id' => $baseProductId,
                    ])
                );
                foreach ($built as $item) {
                    $subtotal += $item['subtotal'];
                    $orderItemsData[] = $item;
                }
            }

            foreach ($customItemsInput as $customItem) {
                $orderQty = max(1, (int) ($customItem['quantity'] ?? 1));
                $built = $this->buildCustomOrderItems($customItem, $orderQty);
                foreach ($built as $item) {
                    $subtotal += $item['subtotal'];
                    $orderItemsData[] = $item;
                }
            }

            if (empty($orderItemsData)) {
                throw ValidationException::withMessages([
                    'cart' => 'Keranjang masih kosong.',
                ]);
            }

            $productIds = array_values(array_filter(array_column($orderItemsData, 'product_id')));
            $hasPackage = !empty($productIds) && Product::whereIn('product_id', $productIds)
                ->where('product_type', 'package')
                ->exists();

            $courier = $validated['shipping_courier']
                ?? ($hasPackage ? 'velasolaris_cargo' : 'jne_reg');

            $shippingCost = match ($courier) {
                'jne_reg' => 25000,
                'jnt_exp' => 28000,
                'sicepat_kargo' => 22000,
                'velasolaris_cargo' => $hasPackage ? 0 : 45000,
                'pickup_store' => 0,
                default => 0,
            };
            $total = $subtotal + $shippingCost;

            // Buat nomor pesanan
            $orderNumber = 'VS-' . now()->format('YmdHis')
                . '-' . strtoupper(
                    substr(uniqid(), -5)
                );

            // Simpan data pesanan
            $order = Order::create([
                'user_id' => $request->user()->id,
                'order_number' => $orderNumber,
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'total' => $total,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'payment_method' => $validated['payment_method'] ?? null,
                'shipping_courier' => $courier,
                'customer_name' => $validated['customer_name'],
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'city' => $validated['city'],
                'province' => $validated['province'],
                'postal_code' => $validated['postal_code'],
                'notes' => $validated['notes'] ?? null,
            ]);

            // Simpan detail pesanan dan kurangi stok (untuk paket standar)
            foreach ($orderItemsData as $itemData) {
                $shouldDecrement = !empty($itemData['decrement_stock']);
                unset($itemData['decrement_stock']);

                OrderItem::create(array_merge(
                    ['order_id' => $order->order_id],
                    $itemData
                ));

                if ($shouldDecrement && !empty($itemData['product_id'])) {
                    Product::where(
                        'product_id',
                        $itemData['product_id']
                    )->decrement(
                        'stock',
                        $itemData['quantity']
                    );
                }
            }

            // Kosongkan keranjang aktif jika checkout dari keranjang
            if ($cart && !$directCheckout) {
                CartItem::where('cart_id', $cart->cart_id)->delete();
                $cart->update([
                    'status' => 'checked_out',
                ]);
            }

            return $order;
        });

        $order->load('items.product:product_id,product_type,slug,img');

        return response()->json([
            'message' => 'Checkout berhasil. Pesanan berhasil dibuat.',
            'order' => $order,
        ], 201);
    }

    // Customer melihat daftar pesanan miliknya
    public function index(Request $request)
    {
        $orders = Order::where('user_id', $request->user()->id)
            ->with('items.product:product_id,product_type,slug,img')
            ->latest('created_at')
            ->paginate(50);

        return response()->json([
            'message' => 'Daftar pesanan berhasil diambil.',
            'orders' => $orders,
        ]);
    }

    // Customer melihat detail pesanan miliknya
    public function show(Request $request, int $order)
    {
        $order = Order::where('user_id', $request->user()->id)
            ->where('order_id', $order)
            ->with('items.product:product_id,product_type,slug,img')
            ->firstOrFail();

        return response()->json([
            'message' => 'Detail pesanan berhasil diambil.',
            'order' => $order,
        ]);
    }
}
