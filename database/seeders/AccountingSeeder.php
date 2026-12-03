<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Journal;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Chart of accounts for a small Thai online shop (codes follow the usual
 * 1 asset / 2 liability / 3 equity / 4 income / 5 expense layout) and the
 * five journals. Safe to run again: existing rows are left as they are.
 */
class AccountingSeeder extends Seeder
{
    public const ACCOUNTS = [
        // code, name, Thai name, type, subtype
        ['1101', 'Cash on hand', 'เงินสด', 'asset', 'cash'],
        ['1102', 'Bank account', 'เงินฝากธนาคาร', 'asset', 'bank'],
        ['1111', 'Receivable – TikTok Shop', 'ลูกหนี้ TikTok Shop', 'asset', 'receivable'],
        ['1112', 'Receivable – Shopee', 'ลูกหนี้ Shopee', 'asset', 'receivable'],
        ['1113', 'Receivable – Lazada', 'ลูกหนี้ Lazada', 'asset', 'receivable'],
        ['1114', 'Receivable – direct customers', 'ลูกหนี้การค้า', 'asset', 'receivable'],
        ['1201', 'Inventory', 'สินค้าคงเหลือ', 'asset', 'inventory'],
        ['1301', 'Input VAT', 'ภาษีซื้อ', 'asset', 'tax'],
        ['1302', 'Prepaid expenses', 'ค่าใช้จ่ายจ่ายล่วงหน้า', 'asset', null],
        ['1501', 'Equipment', 'อุปกรณ์', 'asset', 'fixed'],
        ['1502', 'Accumulated depreciation', 'ค่าเสื่อมราคาสะสม', 'asset', 'fixed'],
        ['2101', 'Accounts payable – suppliers', 'เจ้าหนี้การค้า', 'liability', 'payable'],
        ['2102', 'Accrued expenses', 'ค่าใช้จ่ายค้างจ่าย', 'liability', null],
        ['2201', 'Output VAT', 'ภาษีขาย', 'liability', 'tax'],
        ['2202', 'Withholding tax payable', 'ภาษีหัก ณ ที่จ่ายค้างจ่าย', 'liability', 'tax'],
        ['2301', 'Loan from owner', 'เงินกู้ยืมจากเจ้าของ', 'liability', null],
        ['3101', "Owner's capital", 'ทุน', 'equity', null],
        ['3201', 'Retained earnings', 'กำไรสะสม', 'equity', null],
        ['3301', 'Owner drawings', 'ถอนใช้ส่วนตัว', 'equity', null],
        ['4101', 'Sales – TikTok Shop', 'รายได้จากการขาย TikTok Shop', 'income', 'sales'],
        ['4102', 'Sales – Shopee', 'รายได้จากการขาย Shopee', 'income', 'sales'],
        ['4103', 'Sales – Lazada', 'รายได้จากการขาย Lazada', 'income', 'sales'],
        ['4104', 'Sales – direct', 'รายได้จากการขายตรง', 'income', 'sales'],
        ['4201', 'Other income', 'รายได้อื่น', 'income', null],
        ['5101', 'Cost of goods sold', 'ต้นทุนขาย', 'expense', 'cogs'],
        ['5102', 'Inventory adjustments', 'ปรับปรุงสินค้าคงเหลือ', 'expense', 'cogs'],
        ['5201', 'Marketplace fees', 'ค่าธรรมเนียมแพลตฟอร์ม', 'expense', null],
        ['5202', 'Shipping', 'ค่าขนส่ง', 'expense', null],
        ['5203', 'Advertising', 'ค่าโฆษณา', 'expense', null],
        ['5204', 'Packaging', 'ค่าบรรจุภัณฑ์', 'expense', null],
        ['5205', 'Bank charges', 'ค่าธรรมเนียมธนาคาร', 'expense', null],
        ['5206', 'Depreciation', 'ค่าเสื่อมราคา', 'expense', null],
        ['5299', 'Other expenses', 'ค่าใช้จ่ายอื่น', 'expense', null],
    ];

    public const JOURNALS = [
        ['SAL', 'Sales', 'sale', null],
        ['PUR', 'Purchases', 'purchase', '2101'],
        ['BNK', 'Bank', 'bank', '1102'],
        ['CSH', 'Cash', 'cash', '1101'],
        ['MISC', 'Miscellaneous', 'general', null],
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as [$code, $name, $th, $type, $subtype]) {
            Account::firstOrCreate(['code' => $code], ['name' => $name, 'name_th' => $th, 'type' => $type, 'subtype' => $subtype]);
        }

        foreach (self::JOURNALS as [$code, $name, $type, $account]) {
            Journal::firstOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'default_account_id' => $account ? Account::where('code', $account)->value('id') : null,
            ]);
        }

        Setting::firstOrCreate(['key' => 'vat_registered'], ['value' => '0', 'description' => 'Shop is VAT-registered: split 7% VAT out of sales (Output VAT 2201) and out of platform fees / expenses (Input VAT 1301). 1 = yes, 0 = no (default)']);
        Setting::firstOrCreate(['key' => 'vat_rate'], ['value' => '7', 'description' => 'VAT rate in percent, used only when vat_registered = 1']);
        Setting::firstOrCreate(['key' => 'accounting_auto_post'], ['value' => '1', 'description' => 'Post journal entries automatically for receipts, shipments, returns, expenses, payouts and stock adjustments (1 = yes, 0 = no)']);
        Setting::firstOrCreate(['key' => 'accounting_lock_date'], ['value' => '', 'description' => 'Lock date (YYYY-MM-DD). Nothing can be posted on or before it.']);
        Setting::firstOrCreate(['key' => 'expense_paid_from'], ['value' => '1102', 'description' => 'Account code expenses are paid from (1102 bank, 1101 cash)']);
    }
}
