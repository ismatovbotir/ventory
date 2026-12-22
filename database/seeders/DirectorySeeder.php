<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\LabelTemplate;
use App\Models\Region;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * Starting system directories: countries, the regions of Uzbekistan, Kazakhstan
 * and Tajikistan with their cities (centre first), equipment categories (two levels, with icons) and brands. Safe to run again (matched by
 * the English name); the super admin manages them afterwards.
 */
class DirectorySeeder extends Seeder
{
    /** [uz, ru, en] */
    private const COUNTRIES = [
        ['Oʻzbekiston', 'Узбекистан', 'Uzbekistan'],
        ['Qozogʻiston', 'Казахстан', 'Kazakhstan'],
        ['Tojikiston', 'Таджикистан', 'Tajikistan'],
    ];

    /**
     * Regions per country (by English name): region [uz, ru, en] => cities [uz, ru, en];
     * the first city is the region's administrative centre.
     */
    private const REGIONS = [
        'Uzbekistan' => [
            [['Qoraqalpogʻiston Respublikasi', 'Республика Каракалпакстан', 'Republic of Karakalpakstan'], [
                ['Nukus', 'Нукус', 'Nukus'], ['Xoʻjayli', 'Ходжейли', 'Khojeyli'], ['Taxiatosh', 'Тахиаташ', 'Takhiatash'],
                ['Toʻrtkoʻl', 'Турткуль', 'Turtkul'], ['Beruniy', 'Беруни', 'Beruniy'], ['Chimboy', 'Чимбай', 'Chimbay'],
                ['Qoʻngʻirot', 'Кунград', 'Kungrad'], ['Moʻynoq', 'Муйнак', 'Muynak'], ['Mangʻit', 'Мангит', 'Mangit'],
                ['Shumanay', 'Шуманай', 'Shumanay'], ['Boʻston', 'Бустон', 'Bustan'], ['Xalqobod', 'Халкабад', 'Khalkabad'],
            ]],
            [['Andijon viloyati', 'Андижанская область', 'Andijan Region'], [
                ['Andijon', 'Андижан', 'Andijan'], ['Asaka', 'Асака', 'Asaka'], ['Xonobod', 'Ханабад', 'Khanabad'],
                ['Shahrixon', 'Шахрихан', 'Shahrikhan'], ['Qorasuv', 'Карасу', 'Karasu'], ['Marhamat', 'Мархамат', 'Marhamat'],
                ['Paxtaobod', 'Пахтаабад', 'Pakhtaabad'], ['Xoʻjaobod', 'Ходжаабад', 'Khodjaabad'], ['Poytugʻ', 'Пайтуг', 'Paytug'],
                ['Qoʻrgʻontepa', 'Кургантепа', 'Kurgantepa'],
            ]],
            [['Buxoro viloyati', 'Бухарская область', 'Bukhara Region'], [
                ['Buxoro', 'Бухара', 'Bukhara'], ['Kogon', 'Каган', 'Kagan'], ['Gʻijduvon', 'Гиждуван', 'Gijduvan'],
                ['Qorakoʻl', 'Каракуль', 'Karakul'], ['Gazli', 'Газли', 'Gazli'], ['Romitan', 'Ромитан', 'Romitan'],
                ['Vobkent', 'Вабкент', 'Vabkent'], ['Shofirkon', 'Шафиркан', 'Shafirkan'], ['Galaosiyo', 'Галаосиё', 'Galaosiyo'],
                ['Olot', 'Алат', 'Alat'],
            ]],
            [['Fargʻona viloyati', 'Ферганская область', 'Fergana Region'], [
                ['Fargʻona', 'Фергана', 'Fergana'], ['Qoʻqon', 'Коканд', 'Kokand'], ['Margʻilon', 'Маргилан', 'Margilan'],
                ['Quvasoy', 'Кувасай', 'Kuvasay'], ['Quva', 'Кува', 'Kuva'], ['Rishton', 'Риштан', 'Rishtan'],
                ['Beshariq', 'Бешарык', 'Besharyk'], ['Yaypan', 'Яйпан', 'Yaypan'],
            ]],
            [['Jizzax viloyati', 'Джизакская область', 'Jizzakh Region'], [
                ['Jizzax', 'Джизак', 'Jizzakh'], ['Gagarin', 'Гагарин', 'Gagarin'], ['Doʻstlik', 'Дустлик', 'Dustlik'],
                ['Gʻallaorol', 'Галляарал', 'Gallaaral'], ['Paxtakor', 'Пахтакор', 'Pakhtakor'],
                ['Marjonbuloq', 'Марджанбулак', 'Marjanbulak'], ['Dashtobod', 'Даштобод', 'Dashtobod'],
            ]],
            [['Qashqadaryo viloyati', 'Кашкадарьинская область', 'Kashkadarya Region'], [
                ['Qarshi', 'Карши', 'Karshi'], ['Shahrisabz', 'Шахрисабз', 'Shahrisabz'], ['Kitob', 'Китаб', 'Kitab'],
                ['Gʻuzor', 'Гузар', 'Guzar'], ['Muborak', 'Мубарек', 'Mubarek'], ['Koson', 'Касан', 'Kasan'],
                ['Beshkent', 'Бешкент', 'Beshkent'], ['Chiroqchi', 'Чиракчи', 'Chirakchi'], ['Yakkabogʻ', 'Яккабаг', 'Yakkabag'],
                ['Qamashi', 'Камаши', 'Kamashi'], ['Tolimarjon', 'Талимарджан', 'Talimarjan'],
            ]],
            [['Xorazm viloyati', 'Хорезмская область', 'Khorezm Region'], [
                ['Urganch', 'Ургенч', 'Urgench'], ['Xiva', 'Хива', 'Khiva'], ['Pitnak', 'Питнак', 'Pitnak'],
                ['Gurlan', 'Гурлен', 'Gurlen'], ['Xonqa', 'Ханка', 'Khanka'], ['Hazorasp', 'Хазарасп', 'Khazarasp'],
                ['Shovot', 'Шават', 'Shavat'],
            ]],
            [['Namangan viloyati', 'Наманганская область', 'Namangan Region'], [
                ['Namangan', 'Наманган', 'Namangan'], ['Chust', 'Чуст', 'Chust'], ['Pop', 'Пап', 'Pap'],
                ['Chortoq', 'Чартак', 'Chartak'], ['Kosonsoy', 'Касансай', 'Kasansay'], ['Uchqoʻrgʻon', 'Учкурган', 'Uchkurgan'],
                ['Toʻraqoʻrgʻon', 'Туракурган', 'Turakurgan'], ['Haqqulobod', 'Хаккулабад', 'Khakkulabad'], ['Uychi', 'Уйчи', 'Uychi'],
            ]],
            [['Navoiy viloyati', 'Навоийская область', 'Navoiy Region'], [
                ['Navoiy', 'Навои', 'Navoiy'], ['Zarafshon', 'Зарафшан', 'Zarafshan'], ['Uchquduq', 'Учкудук', 'Uchkuduk'],
                ['Nurota', 'Нурата', 'Nurata'], ['Qiziltepa', 'Кызылтепа', 'Kyzyltepa'], ['Karmana', 'Кармана', 'Karmana'],
                ['Yangirabod', 'Янгирабад', 'Yangirabad'],
            ]],
            [['Samarqand viloyati', 'Самаркандская область', 'Samarkand Region'], [
                ['Samarqand', 'Самарканд', 'Samarkand'], ['Kattaqoʻrgʻon', 'Каттакурган', 'Kattakurgan'], ['Urgut', 'Ургут', 'Urgut'],
                ['Ishtixon', 'Иштыхан', 'Ishtikhan'], ['Juma', 'Джума', 'Juma'], ['Bulungʻur', 'Булунгур', 'Bulungur'],
                ['Chelak', 'Челек', 'Chelek'], ['Oqtosh', 'Акташ', 'Aktash'], ['Payariq', 'Пайарык', 'Payarik'],
            ]],
            [['Surxondaryo viloyati', 'Сурхандарьинская область', 'Surkhandarya Region'], [
                ['Termiz', 'Термез', 'Termez'], ['Denov', 'Денау', 'Denau'], ['Sherobod', 'Шерабад', 'Sherabad'],
                ['Shoʻrchi', 'Шурчи', 'Shurchi'], ['Boysun', 'Байсун', 'Baysun'], ['Jarqoʻrgʻon', 'Джаркурган', 'Jarkurgan'],
                ['Qumqoʻrgʻon', 'Кумкурган', 'Kumkurgan'], ['Shargʻun', 'Шаргунь', 'Shargun'],
            ]],
            [['Sirdaryo viloyati', 'Сырдарьинская область', 'Syrdarya Region'], [
                ['Guliston', 'Гулистан', 'Gulistan'], ['Yangiyer', 'Янгиер', 'Yangiyer'], ['Shirin', 'Ширин', 'Shirin'],
                ['Sirdaryo', 'Сырдарья', 'Syrdarya'], ['Baxt', 'Бахт', 'Bakht'],
            ]],
            [['Toshkent viloyati', 'Ташкентская область', 'Tashkent Region'], [
                ['Nurafshon', 'Нурафшан', 'Nurafshon'], ['Angren', 'Ангрен', 'Angren'], ['Olmaliq', 'Алмалык', 'Almalyk'],
                ['Chirchiq', 'Чирчик', 'Chirchiq'], ['Bekobod', 'Бекабад', 'Bekabad'], ['Ohangaron', 'Ахангаран', 'Akhangaran'],
                ['Yangiyoʻl', 'Янгиюль', 'Yangiyul'], ['Boʻka', 'Бука', 'Buka'], ['Gʻazalkent', 'Газалкент', 'Gazalkent'],
                ['Keles', 'Келес', 'Keles'], ['Parkent', 'Паркент', 'Parkent'], ['Piskent', 'Пскент', 'Piskent'],
                ['Toʻytepa', 'Тойтепа', 'Toytepa'], ['Chinoz', 'Чиназ', 'Chinaz'], ['Yangiobod', 'Янгиабад', 'Yangiabad'],
                ['Oqqoʻrgʻon', 'Аккурган', 'Akkurgan'], ['Doʻstobod', 'Дустабад', 'Dustabad'],
            ]],
            [['Toshkent shahri', 'город Ташкент', 'Tashkent City'], [
                ['Toshkent', 'Ташкент', 'Tashkent'],
            ]],
        ],
        'Kazakhstan' => [
            [['Abay viloyati', 'Абайская область', 'Abai Region'], [
                ['Semey', 'Семей', 'Semey'], ['Kurchatov', 'Курчатов', 'Kurchatov'], ['Ayagoʻz', 'Аягоз', 'Ayagoz'],
            ]],
            [['Aqmola viloyati', 'Акмолинская область', 'Akmola Region'], [
                ['Koʻkshetov', 'Кокшетау', 'Kokshetau'], ['Stepnogorsk', 'Степногорск', 'Stepnogorsk'],
                ['Shchuchinsk', 'Щучинск', 'Shchuchinsk'], ['Atbasar', 'Атбасар', 'Atbasar'], ['Makinsk', 'Макинск', 'Makinsk'],
                ['Aqkoʻl', 'Акколь', 'Akkol'], ['Ereymentau', 'Ерейментау', 'Yereymentau'], ['Qosshi', 'Косшы', 'Kosshy'],
            ]],
            [['Aqtoʻbe viloyati', 'Актюбинская область', 'Aktobe Region'], [
                ['Aqtoʻbe', 'Актобе', 'Aktobe'], ['Xromtau', 'Хромтау', 'Khromtau'], ['Qandyagash', 'Кандыагаш', 'Kandyagash'],
                ['Shalqar', 'Шалкар', 'Shalkar'], ['Emba', 'Эмба', 'Emba'], ['Alga', 'Алга', 'Alga'],
            ]],
            [['Olmaota viloyati', 'Алматинская область', 'Almaty Region'], [
                ['Qonayev', 'Конаев', 'Konaev'], ['Talgʻar', 'Талгар', 'Talgar'], ['Qaskelen', 'Каскелен', 'Kaskelen'],
                ['Esik', 'Есик', 'Esik'],
            ]],
            [['Atirau viloyati', 'Атырауская область', 'Atyrau Region'], [
                ['Atirau', 'Атырау', 'Atyrau'], ['Qulsari', 'Кульсары', 'Kulsary'],
            ]],
            [['Sharqiy Qozogʻiston viloyati', 'Восточно-Казахстанская область', 'East Kazakhstan Region'], [
                ['Oʻskemen', 'Усть-Каменогорск', 'Oskemen'], ['Ridder', 'Риддер', 'Ridder'], ['Oltoy', 'Алтай', 'Altai'],
                ['Shemonaixa', 'Шемонаиха', 'Shemonaikha'], ['Zaysan', 'Зайсан', 'Zaysan'],
            ]],
            [['Jambil viloyati', 'Жамбылская область', 'Jambyl Region'], [
                ['Taroz', 'Тараз', 'Taraz'], ['Shu', 'Шу', 'Shu'], ['Qoratov', 'Каратау', 'Karatau'], ['Janatas', 'Жанатас', 'Zhanatas'],
            ]],
            [['Jetisuv viloyati', 'Жетысуская область', 'Jetisu Region'], [
                ['Taldiqoʻrgʻon', 'Талдыкорган', 'Taldykorgan'], ['Tekeli', 'Текели', 'Tekeli'], ['Jarkent', 'Жаркент', 'Zharkent'],
                ['Ushtobe', 'Уштобе', 'Ushtobe'], ['Sarqand', 'Сарканд', 'Sarkand'],
            ]],
            [['Qaragʻandi viloyati', 'Карагандинская область', 'Karaganda Region'], [
                ['Qaragʻandi', 'Караганда', 'Karaganda'], ['Temirtov', 'Темиртау', 'Temirtau'], ['Shaxtinsk', 'Шахтинск', 'Shakhtinsk'],
                ['Saran', 'Сарань', 'Saran'], ['Abay', 'Абай', 'Abai'], ['Balxash', 'Балхаш', 'Balkhash'],
                ['Priozersk', 'Приозёрск', 'Priozersk'],
            ]],
            [['Qoʻstanay viloyati', 'Костанайская область', 'Kostanay Region'], [
                ['Qoʻstanay', 'Костанай', 'Kostanay'], ['Rudniy', 'Рудный', 'Rudny'], ['Lisakovsk', 'Лисаковск', 'Lisakovsk'],
                ['Arqaliq', 'Аркалык', 'Arkalyk'], ['Jitiqara', 'Житикара', 'Zhitikara'], ['Tobil', 'Тобыл', 'Tobyl'],
            ]],
            [['Qiziloʻrda viloyati', 'Кызылординская область', 'Kyzylorda Region'], [
                ['Qiziloʻrda', 'Кызылорда', 'Kyzylorda'], ['Orol', 'Аральск', 'Aral'], ['Qazali', 'Казалинск', 'Kazaly'],
            ]],
            [['Mangʻistov viloyati', 'Мангистауская область', 'Mangystau Region'], [
                ['Aqtov', 'Актау', 'Aktau'], ['Janaozen', 'Жанаозен', 'Zhanaozen'], ['Fort-Shevchenko', 'Форт-Шевченко', 'Fort-Shevchenko'],
            ]],
            [['Shimoliy Qozogʻiston viloyati', 'Северо-Казахстанская область', 'North Kazakhstan Region'], [
                ['Petropavl', 'Петропавловск', 'Petropavl'], ['Tayinsha', 'Тайынша', 'Taiynsha'], ['Bulayevo', 'Булаево', 'Bulaevo'],
                ['Mamlyutka', 'Мамлютка', 'Mamlyutka'], ['Sergeyevka', 'Сергеевка', 'Sergeevka'],
            ]],
            [['Pavlodar viloyati', 'Павлодарская область', 'Pavlodar Region'], [
                ['Pavlodar', 'Павлодар', 'Pavlodar'], ['Ekibastuz', 'Экибастуз', 'Ekibastuz'], ['Aqsu', 'Аксу', 'Aksu'],
            ]],
            [['Turkiston viloyati', 'Туркестанская область', 'Turkistan Region'], [
                ['Turkiston', 'Туркестан', 'Turkistan'], ['Kentov', 'Кентау', 'Kentau'], ['Aris', 'Арыс', 'Arys'],
                ['Sariogʻoch', 'Сарыагаш', 'Saryagash'], ['Lenger', 'Ленгер', 'Lenger'], ['Shardara', 'Шардара', 'Shardara'],
                ['Jetisoy', 'Жетысай', 'Zhetysai'],
            ]],
            [['Ulitov viloyati', 'Улытауская область', 'Ulytau Region'], [
                ['Jezqazgʻan', 'Жезказган', 'Zhezkazgan'], ['Satpayev', 'Сатпаев', 'Satbayev'], ['Qarajal', 'Каражал', 'Karazhal'],
            ]],
            [['Gʻarbiy Qozogʻiston viloyati', 'Западно-Казахстанская область', 'West Kazakhstan Region'], [
                ['Oral', 'Уральск', 'Oral'], ['Aqsoy', 'Аксай', 'Aksai'],
            ]],
            [['Astana shahri', 'город Астана', 'Astana City'], [['Astana', 'Астана', 'Astana']]],
            [['Olmaota shahri', 'город Алматы', 'Almaty City'], [['Olmaota', 'Алматы', 'Almaty']]],
            [['Chimkent shahri', 'город Шымкент', 'Shymkent City'], [['Chimkent', 'Шымкент', 'Shymkent']]],
        ],
        'Tajikistan' => [
            [['Sugʻd viloyati', 'Согдийская область', 'Sughd Region'], [
                ['Xoʻjand', 'Худжанд', 'Khujand'], ['Istaravshan', 'Истаравшан', 'Istaravshan'], ['Panjakent', 'Пенджикент', 'Panjakent'],
                ['Isfara', 'Исфара', 'Isfara'], ['Konibodom', 'Канибадам', 'Konibodom'], ['Guliston', 'Гулистон', 'Guliston'],
                ['Boʻston', 'Бустон', 'Buston'], ['Istiqlol', 'Истиклол', 'Istiqlol'],
            ]],
            [['Xatlon viloyati', 'Хатлонская область', 'Khatlon Region'], [
                ['Boxtar', 'Бохтар', 'Bokhtar'], ['Kulob', 'Куляб', 'Kulob'], ['Norak', 'Нурек', 'Norak'], ['Levakant', 'Левакант', 'Levakant'],
            ]],
            [['Togʻli Badaxshon muxtor viloyati', 'Горно-Бадахшанская автономная область', 'Gorno-Badakhshan Autonomous Region'], [
                ['Xorugʻ', 'Хорог', 'Khorog'],
            ]],
            // No official centre: the districts are governed directly from Dushanbe; Vahdat is listed first.
            [['Respublikaga boʻysunuvchi tumanlar', 'Районы республиканского подчинения', 'Districts of Republican Subordination'], [
                ['Vahdat', 'Вахдат', 'Vahdat'], ['Tursunzoda', 'Турсунзаде', 'Tursunzoda'], ['Hisor', 'Гиссар', 'Hisor'],
                ['Rogʻun', 'Рогун', 'Rogun'],
            ]],
            [['Dushanbe shahri', 'город Душанбе', 'Dushanbe City'], [['Dushanbe', 'Душанбе', 'Dushanbe']]],
        ],
    ];

    /** Category [uz, ru, en, icon] => subcategories [uz, ru, en, icon] */
    private const CATEGORIES = [
        [['POS uskunalari', 'POS-оборудование', 'POS equipment', 'cash-register'], [
            ['Onlayn kassa', 'Онлайн-касса', 'Cash register', 'cash-register'],
            ['POS-kompyuter', 'POS-компьютер', 'POS PC', 'computer'],
            ['POS-monitor (sensorli)', 'POS-монитор (сенсорный)', 'POS monitor', 'monitor'],
            ['POS-klaviatura', 'POS-клавиатура', 'POS keyboard', 'keyboard'],
            ['Bank toʻlov terminali', 'Банковский платёжный терминал', 'Bank payment terminal', 'pos-terminal'],
            ['Shtrix-kod skaneri', 'Сканер штрихкода', 'Barcode scanner', 'barcode-scanner'],
            ['Tarozi', 'Весы', 'Scale', 'scale'],
            ['Yorliq printeri', 'Принтер этикеток', 'Label printer', 'label-printer'],
            ['Chek printeri', 'Принтер чеков', 'Receipt printer', 'receipt-printer'],
            ['Maʼlumot yigʻish terminali', 'Терминал сбора данных', 'Data collection terminal', 'data-terminal'],
            ['Pul qutisi', 'Денежный ящик', 'Cash drawer', 'cash-drawer'],
            ['Xaridor displeyi', 'Дисплей покупателя', 'Customer display', 'customer-display'],
        ]],
        [['Kompyuter va ofis texnikasi', 'Компьютеры и оргтехника', 'Computers and office equipment', 'computer'], [
            ['Kompyuter', 'Компьютер', 'Computer', 'computer'],
            ['Noutbuk', 'Ноутбук', 'Laptop', 'laptop'],
            ['Printer / MFU', 'Принтер / МФУ', 'Printer / MFP', 'printer'],
            ['Planshet', 'Планшет', 'Tablet', 'tablet'],
            ['Ofis jihozlari', 'Офисная техника', 'Office equipment', 'office'],
        ]],
        [['Tarmoq uskunalari', 'Сетевое оборудование', 'Network equipment', 'router'], [
            ['Router / kommutator', 'Роутер / коммутатор', 'Router / switch', 'router'],
            ['Server', 'Сервер', 'Server', 'server'],
            ['UPS', 'ИБП', 'UPS', 'ups'],
        ]],
        [['Televizor va displeylar', 'Телевизоры и дисплеи', 'TV and displays', 'tv'], [
            ['Televizor', 'Телевизор', 'TV', 'tv'],
            ['Monitor', 'Монитор', 'Monitor', 'monitor'],
        ]],
        [['Aloqa vositalari', 'Средства связи', 'Communication equipment', 'radio'], [
            ['Ratsiya', 'Рация', 'Two-way radio', 'radio'],
            ['Statsionar telefon (IP)', 'Стационарный телефон (IP)', 'Desk phone', 'desk-phone'],
            ['Mobil telefon', 'Мобильный телефон', 'Mobile phone', 'smartphone'],
        ]],
        [['Xavfsizlik uskunalari', 'Охранное оборудование', 'Security equipment', 'security-gate'], [
            ['Oʻgʻirlikka qarshi darvozalar (EAS / RFID)', 'Противокражные ворота (EAS / RFID)', 'Anti-theft gates (EAS / RFID)', 'security-gate'],
            ['Videokuzatuv kamerasi', 'Камера видеонаблюдения', 'CCTV camera', 'cctv'],
            ['EAS deaktivator va yechgich', 'EAS-деактиватор и съёмник', 'EAS deactivator and detacher', 'deactivator'],
        ]],
        [['Savdo uskunalari', 'Торговое оборудование', 'Store equipment', 'shelf'], [
            ['Savdo muzlatgichi', 'Торговый холодильник', 'Commercial refrigerator', 'refrigerator'],
            ['Javonlar (stellajlar)', 'Стеллажи', 'Shelving', 'shelf'],
            ['Kassa stoli (kassa boksi)', 'Кассовый бокс', 'Checkout counter', 'checkout'],
            ['Pech / mikrotoʻlqinli pech', 'Печь / СВЧ-печь', 'Oven / microwave', 'oven'],
            ['Kofe mashinasi', 'Кофемашина', 'Coffee machine', 'coffee-machine'],
            ['Suv isitgich (boyler)', 'Водонагреватель (бойлер)', 'Water heater (boiler)', 'water-heater'],
            ['Goʻsht maydalagich', 'Мясорубка', 'Meat grinder', 'meat-grinder'],
            ['Suyak arra (suyak kesgich)', 'Костерезка (ленточная пила)', 'Bone saw', 'bone-saw'],
            ['Muz tayyorlagich (muz generatori)', 'Льдогенератор', 'Ice maker', 'ice-maker'],
            ['Blender', 'Блендер', 'Blender', 'blender'],
            ['Sharbat siqgich', 'Соковыжималка', 'Juicer', 'juicer'],
        ]],
        [['Iqlim uskunalari', 'Климатическое оборудование', 'Climate equipment', 'air-conditioner'], [
            ['Konditsioner', 'Кондиционер', 'Air conditioner', 'air-conditioner'],
            ['Isitgich', 'Обогреватель', 'Heater', 'heater'],
        ]],
    ];

    /** Subcategories marked "Uses consumables" when first created. */
    /** Label sizes: width of the whole row, height (mm), columns side by side without a gap. */
    public const LABEL_SIZES = [
        [30, 20, 1], [40, 20, 1], [40, 30, 1], [58, 30, 1], [58, 40, 1], [58, 60, 1], [58, 80, 1], [80, 40, 4], [100, 100, 1],
    ];

    /** Price tags: width, height (mm), mark between tags, notch width (mm), note in the name. */
    public const PRICE_TAG_SIZES = [
        [40, 65, 'notch_sides', 8, 'notch 8 mm × 2'], [65, 40, 'notch_center', 10, 'notch 10 mm'], [65, 40, 'black_mark', null, 'black mark'],
    ];

    /** Receipt (thermal) paper: width (mm), length (m). */
    public const RECEIPT_SIZES = [[57, 13], [57, 15], [57, 30], [57, 50], [80, 30], [80, 50], [80, 60], [80, 80], [80, 100]];

    /** Ribbons: width (mm), length (m). */
    public const RIBBON_SIZES = [[57, 74], [60, 300], [80, 300], [110, 74], [110, 300], [110, 450]];

    /** Consumable categories [uz, ru, en, icon, type] (master list; the super admin adds subcategories). */
    private const CONSUMABLE_CATEGORIES = [
        ['Yorliqlar', 'Этикетки', 'Labels', 'label-printer', 'label'],
        ['Narx yorliqlari', 'Ценники', 'Price tags', 'label-printer', 'price_tag'],
        ['Chek lentasi', 'Чековая лента', 'Receipt paper', 'receipt-printer', 'receipt'],
        ['Ribbonlar', 'Риббоны', 'Ribbons', 'label-printer', 'ribbon'],
    ];

    private const USES_CONSUMABLES = ['Cash register', 'Scale', 'Label printer', 'Receipt printer', 'Printer / MFP'];

    /** Common equipment brands in the region (names are not translated). */
    /** Units of measure for consumables: [uz, ru, en]. */
    private const UNITS = [
        ['dona', 'шт', 'pcs'], ['rulon', 'рулон', 'roll'], ['pachka', 'пачка', 'pack'], ['quti', 'коробка', 'box'],
        ['m', 'м', 'm'], ['kg', 'кг', 'kg'], ['l', 'л', 'l'],
    ];

    private const BRANDS = [
        'Zebra', 'Honeywell', 'Datalogic', 'Newland', 'Mertech', 'Xprinter', 'TSC', 'Godex', 'Argox',
        'CAS', 'Shtrih-M', 'Atol', 'Sunmi', 'PAX', 'Ingenico', 'Verifone', 'Epson', 'HP', 'Canon',
        'Dell', 'Lenovo', 'Samsung', 'TP-Link', 'MikroTik', 'Hikvision',
    ];

    private const BRAND_CATEGORIES = [
        'Zebra' => ['Label printer', 'Barcode scanner', 'Data collection terminal', 'Receipt printer'],
        'Honeywell' => ['Barcode scanner', 'Data collection terminal', 'Label printer'],
        'Datalogic' => ['Barcode scanner', 'Data collection terminal'],
        'Newland' => ['Barcode scanner', 'Data collection terminal'],
        'Mertech' => ['Barcode scanner', 'Scale', 'Data collection terminal', 'Cash drawer'],
        'Xprinter' => ['Receipt printer', 'Label printer'],
        'TSC' => ['Label printer'],
        'Godex' => ['Label printer'],
        'Argox' => ['Label printer'],
        'CAS' => ['Scale'],
        'Shtrih-M' => ['Cash register', 'Scale', 'Receipt printer'],
        'Atol' => ['Cash register', 'Receipt printer', 'Barcode scanner', 'Data collection terminal', 'Cash drawer'],
        'Sunmi' => ['Cash register', 'POS PC', 'Data collection terminal', 'Customer display', 'Bank payment terminal'],
        'PAX' => ['Bank payment terminal'],
        'Ingenico' => ['Bank payment terminal'],
        'Verifone' => ['Bank payment terminal'],
        'Epson' => ['Receipt printer', 'Printer / MFP'],
        'HP' => ['Computers and office equipment', 'POS PC', 'Server', 'Monitor'],
        'Canon' => ['Printer / MFP', 'Office equipment'],
        'Dell' => ['Computer', 'Laptop', 'Server', 'Monitor'],
        'Lenovo' => ['Computer', 'Laptop', 'Tablet', 'Server', 'Monitor', 'POS PC'],
        'Samsung' => ['TV and displays', 'Tablet', 'Mobile phone'],
        'TP-Link' => ['Router / switch'],
        'MikroTik' => ['Router / switch'],
        'Hikvision' => ['CCTV camera'],
    ];

    public function run(): void
    {
        foreach (self::COUNTRIES as [$uz, $ru, $en]) {
            Country::updateOrCreate(['en' => $en], compact('uz', 'ru'));
        }

        // Common sizes of labels, price tags and receipt paper.
        foreach (self::LABEL_SIZES as [$w, $h, $columns]) {
            LabelTemplate::firstOrCreate(['type' => 'label', 'width_mm' => $w, 'height_mm' => $h, 'columns' => $columns], [
                'name' => "{$w} × {$h} mm".($columns > 1 ? " ({$columns} × ".($w / $columns)." × {$h})" : ''),
            ]);
        }

        foreach (self::PRICE_TAG_SIZES as [$w, $h, $mark, $mm, $note]) {
            LabelTemplate::firstOrCreate(['type' => 'price_tag', 'width_mm' => $w, 'height_mm' => $h, 'mark' => $mark], ['mark_mm' => $mm, 'name' => "{$w} × {$h} mm, {$note}"]);
        }

        foreach (self::RECEIPT_SIZES as [$w, $length]) {
            LabelTemplate::firstOrCreate(['type' => 'receipt', 'width_mm' => $w, 'length_m' => $length], ['name' => "{$w} mm × {$length} m"]);
        }

        foreach (self::RIBBON_SIZES as [$w, $length]) {
            LabelTemplate::firstOrCreate(['type' => 'ribbon', 'width_mm' => $w, 'length_m' => $length], ['name' => "{$w} mm × {$length} m"]);
        }

        foreach (self::REGIONS as $country => $regions) {
            $countryId = Country::where('en', $country)->sole()->id;

            foreach ($regions as [[$uz, $ru, $en], $cities]) {
                $region = Region::updateOrCreate(['en' => $en], ['uz' => $uz, 'ru' => $ru, 'country_id' => $countryId]);

                foreach ($cities as [$cUz, $cRu, $cEn]) {
                    City::updateOrCreate(['en' => $cEn, 'region_id' => $region->id], ['uz' => $cUz, 'ru' => $cRu]);
                }
            }
        }

        // Renamed entries keep their id (models already use them).
        Category::where('en', 'POS terminal')->update(['en' => 'Bank payment terminal']);
        Category::where('en', 'Store fixtures')->update(['en' => 'Store equipment']);
        Category::where('en', 'Oven')->update(['en' => 'Oven / microwave']);
        // The refrigeration main category (no subcategories) becomes a subcategory of Store equipment.
        Category::where('en', 'Commercial refrigeration')->whereNotExists(fn ($q) => $q->from('categories as c')->whereColumn('c.parent_id', 'categories.id'))
            ->update(['en' => 'Commercial refrigerator']);

        foreach (self::CATEGORIES as [[$uz, $ru, $en, $icon], $children]) {
            $parent = Category::updateOrCreate(['en' => $en], ['uz' => $uz, 'ru' => $ru, 'icon' => $icon, 'parent_id' => null]);

            foreach ($children as [$cUz, $cRu, $cEn, $cIcon]) {
                $child = Category::updateOrCreate(['en' => $cEn], ['uz' => $cUz, 'ru' => $cRu, 'icon' => $cIcon, 'parent_id' => $parent->id]);
                // Printing devices use consumables; set only on a new entry so the super admin's choice is kept.
                if ($child->wasRecentlyCreated && in_array($cEn, self::USES_CONSUMABLES, true)) {
                    $child->update(['uses_consumables' => true]);
                }
            }
        }

        // Consumable categories come after the equipment ones.
        foreach (self::CONSUMABLE_CATEGORIES as [$uz, $ru, $en, $icon, $type]) {
            Category::firstOrCreate(['en' => $en, 'parent_id' => null], ['uz' => $uz, 'ru' => $ru, 'icon' => $icon, 'consumable_type' => $type]);
        }

        foreach (self::UNITS as [$uz, $ru, $en]) {
            Unit::firstOrCreate(['en' => $en], compact('uz', 'ru'));
        }

        // Each brand's categories (by English name; a main category covers its subcategories). Only for a brand
        // with none ticked yet, so the super admin's choice is kept.
        foreach (self::BRANDS as $name) {
            $brand = Brand::firstOrCreate(['name' => $name]);
            if (! $brand->categories()->exists()) {
                $brand->categories()->sync(Category::whereIn('en', self::BRAND_CATEGORIES[$name] ?? [])->whereNull('consumable_type')->pluck('id'));
            }
        }
    }
}
