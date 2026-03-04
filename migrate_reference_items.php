<?php
/**
 * One-time migration: Import all reference items from POS ESSENTIAL ITEMS
 * into the preorder po_items table.
 *
 * Run once: php migrate_reference_items.php
 */
require_once 'config/database.php';
require_once 'includes/functions.php';

// --------------------------------------------------
// Supplier IDs (from grocery_pos_db.supplier)
// --------------------------------------------------
define('SUP_SUYSING',     12);
define('SUP_TEBEEMINI',   43);
define('SUP_MEAT_BOY',    46);
define('SUP_BURLINGTON',  55);
define('SUP_NORA',        62);
define('SUP_RUDDY',       63);
define('SUP_MARIA_BIGAS', 64);
define('SUP_TRIPLEX',     65);

// --------------------------------------------------
// Category IDs (from preorder.po_categories)
// --------------------------------------------------
define('CAT_MEAT',          1);
define('CAT_FISH',          2);
define('CAT_VEGETABLES',    3);
define('CAT_FRUITS',        4);
define('CAT_DRY_GOODS',     5);
define('CAT_CANNED_GOODS',  6);
define('CAT_BEVERAGES',     7);
define('CAT_OTHERS',        8);
define('CAT_PERSONAL_CARE', 9);
define('CAT_HOUSEHOLD',     10);

// --------------------------------------------------
// Unit IDs (from preorder.po_units)
// --------------------------------------------------
define('UNIT_KG',     1);
define('UNIT_PCS',    2);
define('UNIT_PACK',   3);
define('UNIT_BUNDLE', 4);
define('UNIT_CAN',    5);
define('UNIT_BOTTLE', 6);
define('UNIT_LITER',  7);
define('UNIT_DOZ',    8);

// --------------------------------------------------
// Items to add (grouped by category)
// Format: array(item_name, category_id, unit_id, supplier_id, description)
// --------------------------------------------------
$new_items = array(
    // ── BATH SOAP ── (Personal Care, from Suysing)
    array('Dove Soap Pink Beauty Bar 135g',           CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Bath Soap'),
    array('Safeguard Soap Arctic Fresh 160g',         CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Bath Soap'),
    array('Safeguard Soap Ivory White Care 125g',     CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Bath Soap'),
    array('Safeguard Soap Pure White 130g',           CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Bath Soap'),
    array('Silka Soap Papaya 65g',                    CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Bath Soap'),

    // ── SHAMPOO ── (Personal Care, from Suysing)
    array('Creamsilk Keratin Damage Repair 18ml',     CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Shampoo'),
    array('H&S Antibac Shampoo 12ml',                 CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Shampoo'),
    array('Palmolive Conditioner Shampoo 180ml',      CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Shampoo'),
    array('Palmolive Shampoo Ultra Smooth 15ml',      CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Shampoo'),
    array('Pantene Shampoo Hair Fall Control 12ml',   CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Shampoo'),
    array('Pantene Shampoo Total Damage Care 12ml',   CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Shampoo'),

    // ── CONDITIONER ── (Personal Care, from Suysing)
    array('Creamsilk Conditioner Hairfall Defense 11ml', CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Conditioner'),
    array('Creamsilk Treatment Rebond Straight 18ml',   CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Conditioner'),
    array('Pantene Conditioner Collagen 13ml',           CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Conditioner'),
    array('Vita Keratin Deep Repair Black 24ml',         CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Conditioner'),

    // ── TOOTHPASTE ── (Personal Care, from Suysing)
    array('Colgate Cooling Crystals 20g',              CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothpaste'),
    array('Colgate Toothpaste CC P. Ice 120g x2',     CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothpaste'),
    array('Colgate Toothpaste Cooling Crystals 63g',   CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothpaste'),
    array('Colgate Toothpaste Great Regular 195g',     CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothpaste'),
    array('Colgate Toothpaste Regular 22g',            CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothpaste'),
    array('Colgate Toothpaste Triple Action 66g',      CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothpaste'),
    array('Colgate Toothpaste Triple Action 120g',     CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothpaste'),
    array('Hapee Toothpaste Menthol Red 100ml',        CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothpaste'),

    // ── TOOTHBRUSH ── (Personal Care, from Suysing)
    array('Colgate Classic Toothbrush Deep Clean',     CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothbrush'),
    array('Colgate Toothbrush Classic Adult',          CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothbrush'),
    array('Colgate Toothbrush Flexi',                  CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Toothbrush'),

    // ── MOUTHWASH / HYGIENE ── (Personal Care, from Suysing)
    array('Colgate Plax Peppermint 60ml',              CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Mouthwash'),
    array('Babyflo Gentle Buds Blue 200T',             CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Cotton Buds'),
    array('Johnsons Baby Powder Classic 25g',          CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Baby Powder'),
    array('Rexona Deo-Lotion Men Quantum Dry 3ml',    CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Deodorant'),
    array('Rexona Deo-Lotion Women Passion 3ml',      CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Deodorant'),
    array('Rexona Deo-Lotion Women Powder Dry 3ml',   CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Deodorant'),
    array('Youngs Tawas Powder 50g',                   CAT_PERSONAL_CARE, UNIT_PCS, SUP_SUYSING, 'Tawas'),

    // ── FEMININE NAPKIN / PADS ── (Personal Care, from Suysing)
    array('Charmee Napkin Cottony No Wings 8s',        CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Charmee Napkin Cottony w/Wings 8s',         CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Charmee Panty Liner Breath GrnTea 20s',    CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Panty Liner'),
    array('Charmee Panty Liner Breathable 20s',       CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Panty Liner'),
    array('Charmee Dry Net w/Wings 8s',               CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Charmee Napkin All Night Black',            CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Charmee Napkin Breathable Lavender 8s',    CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Charmee Panty Liner Go-Girl 20s',          CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Panty Liner'),
    array('Modess Napkin Sulit Pack Regular',          CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Modess Dry Regular Maxi No Wings 8s',      CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Modess Napkin All Night Wings 10 Pads',    CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Modess Napkin All Night Wings 4 Pads',     CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Modess Napkin Regular Wings 8 Pads',       CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Sisters Day Maxi With Wings 8s',           CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Sisters Napkin Day Maxi Non Wings 8s',     CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Sisters Night Plus With Wings 8 Pads',     CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Those Days Napkin All Night Wings 8s',     CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Those Days Napkin Wings 8s',               CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Feminine Napkin'),
    array('Those Days Panty Liner Budget Pack 8s',    CAT_PERSONAL_CARE, UNIT_PACK, SUP_SUYSING, 'Panty Liner'),

    // ── BAR DETERGENT ── (Household, from Suysing)
    array('Champion Bar Sunny Fresh 390g',             CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Bar Detergent'),
    array('Surf Bar w/Fabcon Sunfresh Yellow 360g',    CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Bar Detergent'),
    array('Tide Bar Nature Fresh 380g',                CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Bar Detergent'),

    // ── POWDER / LIQUID DETERGENT ── (Household, from Suysing)
    array('Ariel Liquid w/Downy 54g',                  CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Liquid Detergent'),
    array('Ariel Powder Sunrise Fresh 630g',           CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),
    array('Breeze Liquid w/Downy 64ml',                CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Liquid Detergent'),
    array('Calla Powder Floral Fresh 45g',             CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),
    array('Calla Powder Kalamansi Magic 45g',          CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),
    array('Calla Powder Rose Garden 800g',             CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),
    array('Calla Powder Summer Fresh 100g',            CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),
    array('Calla Powder Floral Fresh 100g',            CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),
    array('Champion Powder Citrus Fresh 120g',         CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),
    array('Surf Fabcon Luxe Perfume 40ml',             CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Fabric Softener'),
    array('Surf Powder Purple Blooms 1.1kg',           CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),
    array('Surf Powder Sunfresh Yellow 1.1kg',         CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Powder Detergent'),

    // ── FABRIC SOFTENER ── (Household, from Suysing)
    array('Del Fabric Softener Lavender 33ml',         CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Fabric Softener'),
    array('Downy Fabric Garden Bloom 69ml',            CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Fabric Softener'),
    array('Downy Garden Bloom 24ml',                   CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Fabric Softener'),
    array('Downy Passion Perfume 41ml',                CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Fabric Softener'),

    // ── DISHWASHING ── (Household, from Suysing)
    array('Axion Paste Lime Kalamansi 350g',           CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Dishwashing Paste'),
    array('Joy Kalamansi Dishwashing 250ml',           CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Dishwashing Liquid'),
    array('Joy Kalamansi Dishwashing 475ml',           CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Dishwashing Liquid'),
    array('Joy Lemon Dishwashing 250ml',               CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Dishwashing Liquid'),
    array('Smart Dishwashing Liquid Kalamansi 20ml',   CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Dishwashing Liquid'),
    array('Smart Dishwashing Paste Kalamansi 200g',    CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Dishwashing Paste'),
    array('Smart Dishwashing Paste Lemon 200g',        CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Dishwashing Paste'),

    // ── BLEACH ── (Household, from Suysing)
    array('Zonrox Bleach Original 250ml',              CAT_HOUSEHOLD, UNIT_PCS, SUP_SUYSING, 'Bleach'),

    // ── PAPER CUPS/PLATES ── (Household, from Suysing)
    array('Savers Paper Cup 6.5oz',                    CAT_HOUSEHOLD, UNIT_PACK, SUP_SUYSING, 'Paper Cups'),
    array('Savers Paper Cups 8oz',                     CAT_HOUSEHOLD, UNIT_PACK, SUP_SUYSING, 'Paper Cups'),

    // ── TISSUE / PAPER ── (Household, from Tebeemini & Triplex)
    array('Bathroom Tissue',                           CAT_HOUSEHOLD, UNIT_PCS, SUP_TEBEEMINI, 'Tissue'),
    array('Interfolded Paper Towel',                   CAT_HOUSEHOLD, UNIT_PACK, SUP_TEBEEMINI, 'Paper Towel'),
    array('Tissue Paper',                              CAT_HOUSEHOLD, UNIT_PCS, SUP_TRIPLEX,   'Tissue'),

    // ── COOKING OIL (additional) ── (Dry Goods, from Suysing)
    array('Jolly Oil Canola 1L',                       CAT_DRY_GOODS, UNIT_BOTTLE, SUP_SUYSING, 'Cooking Oil'),

    // ── COFFEE ── (Beverages, from Suysing)
    array('Great Taste White Crema Twin Pack 50g',     CAT_BEVERAGES, UNIT_PCS, SUP_SUYSING, 'Instant Coffee'),

    // ── POWDERED JUICE ── (Beverages, from Suysing)
    array('Tang Powder Juice Iced Tea Apple 19g',      CAT_BEVERAGES, UNIT_PCS, SUP_SUYSING, 'Powdered Juice'),

    // ── FRESH EGG (from Ruddy Tan) ──
    array('Fresh Egg (Tray - Ruddy Tan)',              CAT_OTHERS, UNIT_PCS, SUP_RUDDY, 'Fresh Egg per tray, from Ruddy Tan'),

    // ── RICE (from Maria Bigas) ──
    array('Maria Bigas (Rice)',                        CAT_DRY_GOODS, UNIT_PACK, SUP_MARIA_BIGAS, 'Rice from Maria Bigas'),
);

echo "Starting migration: " . count($new_items) . " items to add...\n";

$added   = 0;
$skipped = 0;
$errors  = 0;

foreach ($new_items as $item) {
    $item_name   = $item[0];
    $category_id = $item[1];
    $unit_id     = $item[2];
    $supplier_id = $item[3];
    $description = $item[4];

    // Check for duplicate (by name)
    $check_sql = "SELECT id FROM po_items WHERE item_name = ?";
    $check = db_prepare_execute($conn, $check_sql, 's', array($item_name));
    if ($check !== false) {
        $exists = db_fetch_one($check);
        mysqli_stmt_close($check);
        if ($exists !== null) {
            echo "  SKIP (exists): {$item_name}\n";
            $skipped++;
            continue;
        }
    }

    $result = create_item($conn, array(
        'item_name'   => $item_name,
        'category_id' => $category_id,
        'unit_id'     => $unit_id,
        'supplier_id' => $supplier_id,
        'description' => $description,
        'created_by'  => 1
    ));

    if ($result['success']) {
        echo "  ADDED: {$result['item_code']} - {$item_name}\n";
        $added++;
    } else {
        echo "  ERROR: {$item_name} - {$result['message']}\n";
        $errors++;
    }
}

echo "\n=== Migration Complete ===\n";
echo "Added:   {$added}\n";
echo "Skipped: {$skipped}\n";
echo "Errors:  {$errors}\n";

// Show final counts
$total_sql = "SELECT COUNT(*) AS cnt FROM po_items";
$stmt = db_prepare_execute($conn, $total_sql, '', array());
$row = db_fetch_one($stmt);
mysqli_stmt_close($stmt);
echo "Total items now: {$row['cnt']}\n";

// Per category
$cat_sql = "SELECT c.category_name, COUNT(i.id) AS cnt
            FROM po_categories c
            LEFT JOIN po_items i ON i.category_id = c.id
            GROUP BY c.id, c.category_name
            ORDER BY c.sort_order";
$stmt = db_prepare_execute($conn, $cat_sql, '', array());
$cats = db_fetch_all($stmt);
mysqli_stmt_close($stmt);
echo "\nItems per category:\n";
foreach ($cats as $c) {
    echo "  {$c['category_name']}: {$c['cnt']}\n";
}
