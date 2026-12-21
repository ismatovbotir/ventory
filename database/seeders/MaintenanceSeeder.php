<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\MaintenanceTemplate;
use App\Models\TestTool;
use Illuminate\Database\Seeder;

/**
 * Starter test tools and global maintenance templates (module 09). The super
 * admin edits them on /admin/maintenance. Safe to run again: existing rows
 * (by English name) are left as they are.
 */
class MaintenanceSeeder extends Seeder
{
    /** [uz, ru, en, calibration months or null] */
    private const TOOLS = [
        ['Etalon toshlar toʻplami (M1 sinfi)', 'Набор гирь (класс M1)', 'Reference weight set (class M1)', 12],
        ['Shtrix-kodli test kartasi', 'Тестовая карта штрихкодов', 'Barcode test card', null],
    ];

    /**
     * name [uz, ru, en], categories (en), interval days, counter every, unit, reference,
     * steps: [uz, ru, en, type, unit, min, max, counter, tool (en)]
     */
    private const TEMPLATES = [
        [
            ['Tarozi: haftalik tekshiruv', 'Весы: еженедельная проверка', 'Scale: weekly check'],
            ['Scale'], 7, null, null, 'OIML R 76',
            [
                ['Termokallak aniq test yorligʻini chop etadi', 'Термоголовка печатает чёткую тестовую этикетку', 'Thermal head prints a clear test label', 'check'],
                ['Barcha tugmalar ishlaydi', 'Все кнопки работают', 'All buttons respond', 'check'],
                ['Boʻsh tarozida nol', 'Ноль на пустой платформе', 'Zero with an empty pan', 'measure', 'kg', -0.002, 0.002],
                ['Etalon 1 kg', 'Эталон 1 кг', 'Reference weight 1 kg', 'measure', 'kg', 0.998, 1.002, false, 'Reference weight set (class M1)'],
                ['Etalon 5 kg', 'Эталон 5 кг', 'Reference weight 5 kg', 'measure', 'kg', 4.995, 5.005, false, 'Reference weight set (class M1)'],
                ['Ekssentrisitet: yuk har bir burchakda bir xil', 'Эксцентриситет: показания одинаковы на каждом углу', 'Eccentricity: same reading on every corner', 'check', null, null, null, false, 'Reference weight set (class M1)'],
                ['Test yorligʻi surati', 'Фото тестовой этикетки', 'Photo of the test label', 'photo'],
            ],
        ],
        [
            ['Chek printeri: termokallak va pichoq', 'Принтер чеков: термоголовка и отрезчик', 'Receipt printer: print head and cutter'],
            ['Receipt printer', 'Cash register'], 30, 25, 'km', 'Manufacturer guidance',
            [
                ['Test sahifasi aniq chop etiladi', 'Тестовая страница печатается чётко', 'Self-test page prints clearly', 'check'],
                ['Tushib qolgan nuqtalar va oq chiziqlar yoʻq', 'Нет пропущенных точек и белых полос', 'No missing dots or white lines', 'check'],
                ['Termokallak yurgan masofa', 'Пробег термоголовки', 'Print head distance', 'measure', 'km', null, 50, true],
                ['Pichoq qogʻozni toza kesadi', 'Отрезчик режет ровно', 'Cutter cuts cleanly', 'check'],
                ['Tugmalar va qogʻoz datchigi ishlaydi', 'Кнопки и датчик бумаги работают', 'Buttons and paper sensor work', 'check'],
                ['Test chop etish surati', 'Фото тестовой печати', 'Photo of the test print', 'photo'],
            ],
        ],
        [
            ['Yorliq printeri: xizmat koʻrsatish', 'Принтер этикеток: обслуживание', 'Label printer: service'],
            ['Label printer'], 14, 25, 'km', 'Manufacturer guidance',
            [
                ['Test yorligʻi aniq', 'Тестовая этикетка чёткая', 'Test label is clear', 'check'],
                ['Termokallak yurgan masofa', 'Пробег термоголовки', 'Print head distance', 'measure', 'km', null, 50, true],
                ['Kallak va rolik tozalandi', 'Головка и валик очищены', 'Head and roller cleaned', 'check'],
                ['Test chop etish surati', 'Фото тестовой печати', 'Photo of the test print', 'photo'],
            ],
        ],
        [
            ['Skaner: oʻqish testi', 'Сканер: тест считывания', 'Scanner: read test'],
            ['Barcode scanner', 'Data collection terminal'], 30, null, null, null,
            [
                ['Test kartadagi EAN-13 ni oʻqiydi', 'Считывает EAN-13 с тестовой карты', 'Reads the EAN-13 code on the test card', 'check', null, null, null, false, 'Barcode test card'],
                ['QR kodni oʻqiydi', 'Считывает QR-код', 'Reads a QR code', 'check', null, null, null, false, 'Barcode test card'],
                ['Kabel, batareya va tagligi soz', 'Кабель, аккумулятор и подставка исправны', 'Cable, battery and stand are fine', 'check'],
            ],
        ],
    ];

    /** Instructions shown with a step on the test form: en step name => [uz, ru, en]. */
    private const HELP = [
        'Self-test page prints clearly' => [
            'Printerni oʻchiring, FEED tugmasini bosib turib yoqing va chop etish boshlanganda qoʻyib yuboring. Onlayn kassada xizmat menyusidagi "Test chop etish" bandidan foydalaning. Sahifa toʻliq oʻqilishi kerak.',
            'Выключите принтер, зажмите кнопку FEED и включите; отпустите, когда начнётся печать. На онлайн-кассе используйте пункт «Тестовая печать» в сервисном меню. Страница должна читаться полностью.',
            'Turn the printer off, hold FEED and turn it on; release it when printing starts. On a cash register use "Test print" in the service menu. The whole page must be legible.',
        ],
        'No missing dots or white lines' => [
            'Test sahifasini qarang: vertikal oq chiziqlar va xira joylar boʻlmasligi kerak. Chiziqlar kallak iflos yoki eskirganini bildiradi.',
            'Осмотрите тестовую страницу: не должно быть белых вертикальных полос и бледных участков. Полосы означают грязную или изношенную головку.',
            'Look at the self-test page: no white vertical lines or faint areas. Lines mean a dirty or worn print head.',
        ],
        'Print head distance' => [
            'Masofa test sahifasida (Head distance / Printed length) yoki xizmat menyusida koʻrsatiladi. Kilometrda kiriting.',
            'Пробег печатается на тестовой странице (Head distance / Printed length) или виден в сервисном меню. Введите в километрах.',
            'The distance is printed on the self-test page (Head distance / Printed length) or shown in the service menu. Enter it in km.',
        ],
        'Cutter cuts cleanly' => [
            '3 ta chek chop eting: har biri toʻliq va tekis kesilishi kerak.',
            'Напечатайте 3 чека: каждый должен отрезаться полностью и ровно.',
            'Print 3 receipts: each must be cut fully and straight.',
        ],
        'Photo of the test print' => [
            'Test sahifasini tekis joyda, yaxshi yorugʻlikda, butunlay va seriya raqami koʻrinadigan qilib suratga oling. Surat Telegram guruhida saqlanadi.',
            'Сфотографируйте тестовую страницу целиком на ровной поверхности при хорошем свете, чтобы был виден серийный номер. Фото хранится в группе Telegram.',
            'Photograph the whole test print on a flat surface in good light, with the serial number visible. The photo is kept in the Telegram group.',
        ],
        'Test label is clear' => [
            'Konfiguratsiya yorligʻini chop eting: FEED tugmasini 2 soniya bosib turing (Zebra: bir marta miltillaguncha; TSC/Godex: FEED ni bosib turib yoqing). Matn va shtrix-kodlar aniq boʻlishi kerak.',
            'Напечатайте конфигурационную этикетку: удерживайте FEED 2 секунды (Zebra — до одного мигания; TSC/Godex — включите с зажатой FEED). Текст и штрихкоды должны быть чёткими.',
            'Print the configuration label: hold FEED for 2 seconds (Zebra: until one flash; TSC/Godex: turn on while holding FEED). Text and barcodes must be sharp.',
        ],
        'Head and roller cleaned' => [
            'Kallak va rolikni spirtli qalam (99% izopropil) bilan tozalang, chop etishdan oldin quriting.',
            'Очистите головку и валик спиртовым карандашом (99% изопропил), дайте высохнуть перед печатью.',
            'Clean the head and roller with an alcohol pen (99% isopropyl); let them dry before printing.',
        ],
        'Thermal head prints a clear test label' => [
            'Tarozi menyusidan istalgan PLU uchun yorliq chop eting. Matn, narx va shtrix-kod aniq boʻlishi kerak.',
            'Напечатайте этикетку любого PLU из меню весов. Текст, цена и штрихкод должны быть чёткими.',
            'Print a label for any PLU from the scale menu. Text, price and barcode must be sharp.',
        ],
        'Reference weight 1 kg' => [
            'Tarozi nolni koʻrsatganiga ishonch hosil qiling, 1 kg etalonni platforma markaziga qoʻying va koʻrsatkichni kiriting.',
            'Убедитесь, что весы показывают ноль, поставьте гирю 1 кг в центр платформы и введите показание.',
            'Make sure the scale shows zero, put the 1 kg weight in the centre of the pan and enter the reading.',
        ],
    ];

    public function run(): void
    {
        foreach (self::TOOLS as [$uz, $ru, $en, $months]) {
            TestTool::firstOrCreate(['en' => $en], ['uz' => $uz, 'ru' => $ru, 'calibration_months' => $months]);
        }

        foreach (self::TEMPLATES as [[$uz, $ru, $en], $categories, $days, $every, $unit, $reference, $steps]) {
            if (MaintenanceTemplate::whereNull('holding_id')->where('en', $en)->exists()) {
                continue;
            }

            $template = MaintenanceTemplate::create([
                'uz' => $uz, 'ru' => $ru, 'en' => $en, 'interval_days' => $days,
                'counter_every' => $every, 'counter_unit' => $unit, 'reference' => $reference,
            ]);
            $template->categories()->sync(Category::whereIn('en', $categories)->pluck('id'));

            foreach ($steps as $i => $s) {
                $template->steps()->create([
                    'position' => $i + 1, 'uz' => $s[0], 'ru' => $s[1], 'en' => $s[2], 'type' => $s[3],
                    'unit' => $s[4] ?? null, 'min' => $s[5] ?? null, 'max' => $s[6] ?? null, 'is_counter' => $s[7] ?? false,
                    'test_tool_id' => isset($s[8]) ? TestTool::where('en', $s[8])->value('id') : null,
                    'help' => isset(self::HELP[$s[2]]) ? array_combine(['uz', 'ru', 'en'], self::HELP[$s[2]]) : null,
                ]);
            }
        }
    }
}
