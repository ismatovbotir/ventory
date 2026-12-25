<?php

return [
    'title' => 'Egasi uchun yoʻriqnoma',
    'intro' => 'Kompaniyangizni Ventory’ga qanday ulash va egasi kabinetida ishlash. Birinchi marta tartib bilan oʻqing.',
    'sections' => [
        'start' => [
            'title' => '1. Nimadan boshlash kerak',
            'steps' => [
                'Ventory saytini oching va <b>Roʻyxatdan oʻtish</b> tugmasini bosing.',
                'Tilingizni tanlang. Har bir kompaniya oʻz uskunalarini yuritadi, shuningdek <b>Sotuv va xizmat</b> boʻlimida sotishi, tenderlarga javob berishi va xizmat shartnomalarini tuzishi mumkin.',
                'Ismingiz, e-pochtangiz va kamida 8 belgidan iborat parolni kiriting. Siz kompaniya hisobining <b>egasi</b> boʻlasiz.',
                'Roʻyxatdan oʻtgach, <b>Kompaniya profili</b> sahifasi ochiladi.',
            ],
            'tip' => 'Bu e-pochta va parol saytga ham, mobil ilovaga ham kirish uchun kerak.',
        ],
        'profile' => [
            'title' => '2. Kompaniya profilini toʻldiring',
            'steps' => [
                '<b>Kompaniya nomi</b>: rasmiy nomi, masalan «SavdoMart MChJ».',
                '<b>STIR (INN)</b>: 9 ta raqam. Yakka tartibdagi tadbirkor 14 xonali JSHSHIR kiritishi mumkin. <b>Kompaniyamni boshqa kompaniyalardan yashirish</b>: boshqa kompaniyalar sizni <b>Kompaniyalar</b> sahifasida topmasligi uchun belgilang. Qurilmalaringizni baribir hech kim koʻrmaydi. Chakana tarmoqlar u yerda bir-birini hech qachon koʻrmaydi.',
                '<b>Aloqa telefoni</b> majburiy. Brend va aloqa e-pochtasi — ixtiyoriy. <b>Davlat</b>, <b>Hudud</b>, keyin <b>Shahar</b>ni tanlang: tasdiqlangandan keyin u yerda markaziy ombor yaratiladi. <b>Tuman</b> maydoniga koʻcha va binoni ham yozish mumkin; <b>Manzil</b> avtomatik toʻldiriladi.',
                '<b>Kenglik</b> va <b>Uzunlik</b> — ixtiyoriy: ular ofisingizni xaritada belgilaydi.',
                '<b>Tekshiruvga yuborish</b> tugmasini bosing.',
            ],
            'tip' => 'Koordinatalarni bilish uchun Google Maps yoki Yandex Kartani oching, binongizni sichqonchaning oʻng tugmasi bilan (telefonda — uzoq bosib) bosing va ikki sonni nusxalang, masalan 41.311081 va 69.240562.',
        ],
        'approval' => [
            'title' => '3. Tasdiqlash',
            'steps' => [
                'Ventory jamoasi har bir yangi kompaniyani tekshiradi. Holat <b>Kompaniya profili</b> sahifasining yuqorisida koʻrinadi.',
                '<b>Qoralama</b>: profil hali yuborilmagan.',
                '<b>Tasdiq kutilmoqda</b>: biz tekshiryapmiz. Maʼlumotlarni tuzatib, <b>Saqlash</b>ni bosish mumkin.',
                '<b>Faol</b>: tasdiqlandi. Butun panel ochiladi.',
                '<b>Rad etilgan</b>: nimadir notoʻgʻri. Maʼlumotlarni tekshiring, tuzating va yana <b>Tekshiruvga yuborish</b>ni bosing.',
            ],
            'tip' => 'Kompaniya faol boʻlmaguncha faqat profil va shu yoʻriqnoma ochiq. Shu tariqa barcha mijozlarni soxta kompaniyalardan himoya qilamiz.',
        ],
        'panel' => [
            'title' => '4. Sizning panelingiz',
            'steps' => [
                '<b>Boshqaruv paneli</b> <b>Eʼtibor talab qiladi</b> roʻyxati bilan boshlanadi: muddati oʻtgan testlar, nosoz qurilmalar, kam qolgan zaxira, javobingizni kutayotgan sotuvlar va tenderlar. Qatorni bossangiz, uni hal qiladigan sahifa ochiladi. Raqamli kartochkalar mos qurilmalar roʻyxatini ochadi.',
                'Yuqoridagi qidiruv maydoni istalgan sahifadan topadi: qurilmani ochish uchun seriya yoki inventar raqamini, hujjatni ochish uchun RC-000012 kabi hujjat raqamini, modellar, sarf materiallari, joylashuvlar va xodimlar roʻyxati uchun nomni yozing. Yozayotganingizda u menyu sahifalarini ham taklif qiladi. Kursorni u yerga qoʻyish uchun <b>/</b> ni bosing.',
                'Xira menyu bandlari — <b>Tez orada</b>: ular Ventory rivojlanishi bilan ochiladi.',
                'Kompaniya maʼlumotlarini istalgan vaqtda <b>Kompaniya profili</b>da oʻzgartirish mumkin. U yerda <b>Logotip</b>ni ham yuklang (PNG yoki JPG): u kichraytirilib hujjatlar va takliflaringizda koʻrsatiladi. Tasdiqlangandan keyin oʻzgarishlar darhol saqlanadi. Shu sahifadagi <b>Telegram xabarlari</b> boʻlimida kim qaysi xabarni olishini tanlang: ega (standart), jamoa guruhi yoki masʼul xodimlar. Har kim avval u yerda <b>Telegramni ulash</b> tugmasini bosadi.',
            ],
            'tip' => null,
        ],
        'team' => [
            'title' => '5. Jamoangiz',
            'steps' => [
                '<b>Foydalanuvchilar va rollar</b> sahifasini oching. Uni egasi va administratorlar koʻradi.',
                '<b>Xodim qoʻshish</b> formasida ism, e-pochta, telefon (ixtiyoriy) va parolni kiriting, <b>Rol</b>ni tanlang va <b>Qoʻshish</b> tugmasini bosing. Filial xodimi uchun uning <b>Filiallar</b>ini belgilang.',
                'Rollar: administrator kompaniya profilidan tashqari hammasini qila oladi; omborchi ombor va ehtiyot qismlarni yuritadi; filial xodimi faqat oʻz filiallarini koʻradi; texnik taʼmirlash va xizmat koʻrsatadi; xaridlar menejeri tender oʻtkazadi, kiruvchi sotuvlarni qabul qiladi va katalogni yuritadi; savdo menejeri tenderlarga javob beradi, sotuv hujjatlarini tuzadi va xizmat hududini yuritadi; kuzatuvchi faqat koʻradi.',
                'Xodimga e-pochta va parolni shaxsan yoki shaxsiy xabarda bering. Keyinroq u kirish sahifasidagi «Parolni unutdingizmi?» orqali parolni oʻzgartira oladi.',
                'Rolni oʻzgartirish uchun <b>Oʻzgartirish</b> ni bosing, yangi rolni tanlang va <b>Saqlash</b> ni bosing. Xodim ketganda <b>Oʻzgartirish</b> → <b>Faolsizlantirish</b> ni bosing: u panel va ilovadan chiqariladi va boshqa kira olmaydi, tarixda ismi qoladi. <b>Faollashtirish</b> uni qaytaradi.',
            ],
            'tip' => 'Har bir xodimning oʻz hisobi boʻlsin. Egasining parolini hech qachon bermang.',
        ],
        'stock' => [
            'title' => '6. Qurilmalar va omborlar',
            'steps' => [
                '<b>Joylashuvlar</b> sahifasini oching: <b>Markaziy ombor</b> allaqachon bor. Boshqa omborlar va filiallarni qoʻshish uchun <b>Joylashuv qoʻshish</b> tugmasini bosing va turini tanlang; har bir filialda <b>Xizmat qiluvchi ombor</b> koʻrsatiladi (odatda markaziy ombor). <b>Modellar katalogi</b> sahifasida uskuna modellarini qoʻshing (toifa va brend roʻyxatdan). Filialga ham <b>Masʼul shaxs</b> belgilash mumkin.',
                'Yetkazib berishni qabul qilish uchun <b>Qabul qilish</b> tugmasini bosing: kirim hujjati ochiladi. <b>Sana</b> (sukut boʻyicha bugun), <b>Ombor</b> va <b>Yetkazib beruvchi STIRi</b>ni toʻldiring, soʻng <b>Model</b>, <b>Miqdor</b>ni tanlang va <b>Qatorlar qoʻshish</b> tugmasini bosing: har bir model uchun bitta qator. Qurilmalarning seriya raqamlarini yozish yoki skanerlash uchun qatordagi <b>ID raqamlar</b> tugmasini bosing. Boshqa modellar uchun takrorlang va <b>Tekshirish</b> ni bosing. <b>Qoralamani saqlash</b> hujjatni keyin tugatish uchun saqlaydi (<b>Kirim hujjatlari</b>dagi <b>Tahrirlash</b>); <b>Oʻtkazish</b> (STIR va hisob-faktura raqami kerak) qurilmalarni zaxiraga qoʻshadi. Oʻtkazilgan hujjat qulflanadi: <b>Qoralamaga qaytarish</b> faqat qurilmalari koʻchirilmagan boʻlsa ishlaydi, keyingi tuzatishlar korrektirovka orqali.',
                'Har bir qatorga tizim <b>Inventar raqami</b>ini beradi (ULID); ERP tizimingizda oʻz raqamlari boʻlsa, <b>ERP raqamlari</b> sahifasini oching, har bir qurilmani seriya raqami yoki ID boʻyicha toping va <b>ERP raqami</b>ni kiriting. <b>Seriya raqami</b> ixtiyoriy. Saqlangan hujjatlar <b>Kirim hujjatlari</b> boʻlimida chiqadi va chop etilishi mumkin; raqamni keyin qurilma sahifasida ham oʻzgartirish mumkin.',
                'Katta yetkazib berish uchun <b>Import</b> dan foydalaning: shablonni yuklab oling, Excelda toʻldiring, yuklang, qatorlarni tekshiring va tasdiqlang. Xatoli qatorlar oʻtkazib yuboriladi.',
                '<b>Qurilmalar</b> boʻlimida qurilmalarni belgilang yoki bittasini oching va <b>Amal</b>ni tanlang: boshqa omborga koʻchirish, filialga berish, omborga qaytarish (soz yoki nosoz), hisobdan chiqarish yoki yetkazib beruvchiga qaytarish.',
                'Har bir oʻzgarish <b>Harakatlar jurnali</b> va qurilma tarixida saqlanadi: kim va qachon. Tarixni oʻzgartirib boʻlmaydi.',
                'Uskunalaringiz allaqachon bormi? <b>Tuzatishlar</b> → <b>Boshlangʻich qoldiq</b>ni oching: <b>Model</b>, <b>Miqdor</b> va <b>Joyi</b>ni (ombor yoki filial) tanlang, <b>Qatorlar qoʻshish</b>ni va seriya raqamlari uchun <b>ID raqamlar</b>ni bosing (yoki <b>Excel’dan yuklash</b>: har bir qatori seriya raqamli bitta qurilma yoki soni koʻrsatilgan model boʻlgan faylni yuklang; <b>Nomlarni moslashtirish</b> blokida notanish nomlar nima ekanini tanlang, qatorlarni tekshiring va <b>Qoralama yaratish: … ta qurilma</b>ni bosing), soʻng <b>Oʻtkazish</b>. Yoʻqolgan qurilmalar <b>Hisobdan chiqarish</b> bilan chiqariladi: har birini skanerlang va sababini yozing. Ikkalasini avval qoralama sifatida saqlash mumkin; oʻtkazilgan hujjat <b>Qoralamaga qaytarish</b> bilan faqat qurilmalari ishlatilmagan boʻlsa qaytadi.',
                'Qoldiqni tekshirish uchun <b>Inventarizatsiya</b>ni oching va bitta ombor yoki filial uchun <b>Sanashni boshlash</b>ni bosing. Koʻrgan har bir qurilmani skanerlang (seriya, inventar raqami yoki QR yorliq); yorliq oʻqilmasa, <b>Koʻrildi</b>ni bosing. Xodimlar <b>Tekshiruvga yuborish</b>ni bosadi. Administrator boshqa joyda roʻyxatda turgan, lekin shu yerda qoladigan qurilmalarni belgilab, <b>Sanashni yakunlash</b>ni bosadi: topilmaganlari <b>Tuzatishlar</b> boʻlimidagi hisobdan chiqarish qoralamasiga tushadi. Filialda avval zona yoki joyning QR-kodini skanerlab (yoki uni <b>Zona yoki joy</b>da tanlab), keyin undagi qurilmalarni skanerlash mumkin: qaysilari roʻyxatdagidan boshqa joyda turgani koʻrinadi, <b>Sanashni yakunlash</b> esa belgilanganlarini tuzatadi.',
                '<b>Iznos (eskirish)</b> boʻlimi qurilmalaringiz qanchaga olingani, qancha qiymat yoʻqotgani va bir oy uchun <b>Qoldiq qiymat</b>ni koʻrsatadi: <b>Kategoriya boʻyicha</b>, <b>Joylashuv boʻyicha</b> yoki har bir qurilma boʻyicha; <b>Excel uchun yuklab olish</b> roʻyxatni saqlaydi. Qurilma har oy narx × foiz ÷ 12 qiymat yoʻqotadi, foydalanishga topshirilgan kundan keyingi oydan boshlab. Bu sana qurilma filialga birinchi marta oʻrnatilganda oʻzi toʻldiriladi; qurilma sahifasida <b>Foydalanishga topshirilgan</b> → <b>Oʻzgartirish</b> orqali kiritiladi yoki tuzatiladi. Foiz kategoriyadan olinadi; oʻzingiznikini qoʻyish uchun <b>Modellar katalogi</b>da modelni oching va <b>Iznos, yiliga %</b> maydonini toʻldiring. Narxi, sanasi yoki foizi yoʻq qurilmalar <b>Hisoblanmagan</b> boʻlimida.',
            ],
            'tip' => 'Qurilmalarni omborchilar va administratorlar qabul qiladi va koʻchiradi; kuzatuvchilar faqat koʻradi; filial xodimlari faqat oʻz filiallaridagi qurilmalarni koʻradi.',
        ],
        'branches' => [
            'title' => '7. Filiallar va oʻrnatilgan baza',
            'steps' => [
                '<b>Qurilmalar</b> sahifasini oching: filiallar hududlar boʻyicha guruhlangan va oʻrnatilgan qurilmalar soni koʻrsatilgan. Yangi filial uchun <b>Filial qoʻshish</b> tugmasini bosing (hudud majburiy, shahar ixtiyoriy).',
                'Filialni ochib, undagi qurilmalarni koʻring. <b>Joylashuvlar</b> sahifasida filial yonidagi <b>Zonalar va joylar</b> tugmasini bosing: har bir filialda asosiy zona bor; boshqalarini (moliya, xavfsizlik…) maydoni va <b>Masʼul shaxs</b> bilan, ichiga esa joylarni (kassa, xona, stol, masalan, Kassa 3) qoʻshing. <b>QR-kodlarni chop etish</b> har bir zona va joy uchun QR-kod yaratadi: joyni tanlash uchun uni <b>Topshirish</b> sahifasida, u yerda nima borligini koʻrish uchun <b>Qurilmalar</b> qidiruvida skanerlang. Telefon kamerasi bilan skanerlansa, kod joyni ochadi: uning masʼul shaxsi va u yerdagi barcha qurilmalar. Ombor yoki filial sahifasidagi <b>QR-kod</b> tugmasi joyning oʻz kodini chop etadi.',
                'Qurilmani filialga berishda zona yoki joyni va oʻrnatilgan sanani (odatda bugun) tanlash mumkin. Xodimni masʼul qilish uchun <b>Topshirish</b>dan foydalaning. Qurilmani boshqa filialga oʻtkazish uchun avval uni omborga qaytaring, soʻng qayta bering.',
                '<b>Qurilmalar</b> filiallardagi barcha qurilmalarni koʻrsatadi. Hudud, filial yoki model boʻyicha saralang; <b>30+ kun tekshirilmagan</b> yaqinda hech kim tekshirmagan qurilmalarni koʻrsatadi.',
                'Xodimlar qurilmani joyida koʻrganda qurilma sahifasida <b>Tasdiqlash</b> tugmasini bosadi yoki bir nechtasini belgilab <b>Tanlanganlarni tasdiqlash</b> tugmasini bosadi.',
            ],
            'tip' => 'Hududiy menejer (Foydalanuvchilar va rollar sahifasida) faqat oʻz hududlaridagi filiallar, omborlar va qurilmalarni koʻradi va koʻchiradi.',
        ],
        'consumables' => [
            'title' => '8. Sarf materiallari',
            'steps' => [
                '<b>Sarf materiallari</b> sahifasini oching va <b>Material qoʻshish</b> tugmasini bosing: nomi, <b>Toifa</b> (yorliqlar, narx yorliqlari, chek lentasi, ribbonlar) va oʻlchami, birligi (rulon, pachka…), <b>Minimum</b> zaxira va <b>Mos toifa</b>. <b>Oʻlchami</b>ni rasmlardan tanlang; roʻyxatda yoʻq oʻlcham yoki tur uchun <b>Ventory’ga yozish</b> tugmasidan foydalaning. Agar bor boʻlsa, oʻzingizning <b>ERP kodi</b> va <b>Buxgalteriya kodi</b>ni kiriting. Taʼminotchilarda <b>Sinf kodi (MXIK)</b> va <b>Qadoq kodi</b> ham bor. <b>Modellar katalogi</b>dagi modellarda ham shu kodlar bor. <b>Rasmiy nomi</b> — buxgalter hujjatlarda ishlatadigan nom.',
                'Yetkazib berishlar <b>Sarf materiallarini qabul qilish</b> orqali kiritiladi (<b>Kirim hujjatlari</b> → <b>Sarf materiallari</b> menyusi): ombor, STIR, hisob-faktura va har mahsulot uchun qator (miqdor, narx) bilan bitta hujjat. <b>Qoralamani saqlash</b> yoki <b>Oʻtkazish</b>. Zaxirani koʻchirish uchun mahsulotni belgilang va <b>Koʻchirish yoki berish</b>: omborlar orasida koʻchirish, filialga berish yoki hisobdan chiqarish (sababi bilan).',
                'Berishda <b>Qurilma uchun (seriya raqami)</b> ni kiritish mumkin: material shu qurilma modeliga mos boʻlishi va qurilma filialda oʻrnatilgan boʻlishi kerak.',
                'Filialga berilgan material sarflangan hisoblanadi. Ventory oylik sarfni koʻrsatadi va umumiy zaxira minimumdan kamayganda ogohlantiradi.',
            ],
            'tip' => 'Hududlar va filiallar sahifasidagi har bir filialda unga berilgan sarf materiallari koʻrinadi.',
        ],
        'maintenance' => [
            'title' => '9. Reglament testlari',
            'steps' => [
                'Ventory reglamentlarni tayyorlaydi: har bir turdagi uskunada nima va qanchalik tez-tez tekshiriladi, masalan, tarozilar har hafta (termokallak, tugmalar, nol, etalon toshlar). Ularni <b>Reglamentlar</b> sahifasida koʻring.',
                'Keraksiz reglamentni oʻchiring yoki oʻz qadamlaringiz va chegaralaringizni belgilash uchun <b>Nusxalash va oʻzgartirish</b> tugmasini bosing. Kategoriya yoki aniq modellar uchun <b>Yangi reglament</b> ham qoʻshish mumkin.',
                '<b>Reglament ishlari</b> sahifasida <b>Muddati oʻtgan</b>, <b>14 kun ichida</b> va <b>Barcha rejalashtirilgan</b> koʻrinadi. <b>Testni oʻtkazish</b> tugmasini bosing, har bir qadamga javob bering va <b>Hisobotni saqlash</b> tugmasini bosing. Oʻlchovlar chegaralar ichida boʻlsa, avtomatik oʻtadi. <b>Reglamentlar</b> sahifasidagi <b>Bajaruvchi</b> ustunida <b>Oʻzgartirish</b> ni bosing va <b>Oʻz kuchimiz bilan</b> yoki <b>Autsorsing</b> ni tanlang. Autsorsing uchun shartnoma kerak: taʼminotchi va tugash sanasi undan olinadi, bu sanadan keyin testlar yana oʻz xodimlaringizga oʻtadi. <b>Reglament ishlari</b> sahifasidagi <b>Oylik xulosa</b> har bir filialda rejalashtirilgan va bajarilgan testlarni koʻrsatadi.',
                'Termoprinterlar uchun qurilma sahifasida <b>Koʻrsatkichni kiritish</b> orqali termokallak km ini kiriting. Ventory keyingi testni oldindan hisoblaydi va kallak resursi tugayotganda ogohlantiradi. Kallak almashtirilganda <b>Qism almashtirildi</b> belgisini qoʻying.',
            ],
            'tip' => 'Har bir qadamda yoʻriqnoma (ⓘ) bor, masalan, test sahifasini qanday chop etish. Test chop etish suratlari Telegram guruhida saqlanadi. Hisobotlarni oʻzgartirib boʻlmaydi; chop etish va imzolash uchun Chop etish tugmasini bosing.',
        ],
        'service' => [
            'title' => '10. Taʼminotchilar',
            'steps' => [
                '<b>Taʼminotchilar</b> boʻlimini oching: hudud va model boʻyicha qidiring. Ventory har bir taʼminotchi nimani taʼmirlashini tekshiradi va <b>Vakolatli</b>, <b>Sertifikatlangan</b> yoki <b>Asosiy</b> deb belgilaydi; eng mosi birinchi turadi.',
                'Xizmatlarni autsorsingga berish uchun taʼminotchi yonidagi <b>Xizmat soʻrash</b> tugmasini bosing, har bir modelga kerakli xizmatlarni (reglament turlari, taʼmirlash) belgilang va <b>Soʻrov yuborish</b> tugmasini bosing. Taʼminotchi bajara oladiganlarini belgilab, har biriga narx qoʻyadi va shartnomasini yuboradi; <b>Servis shartnomalari</b> sahifasida <b>Qabul qilish</b> tugmasini bosing. Taʼminotchi qurilmalaringizni emas, model nomlari va sonini koʻradi. <b>Ulanish</b>dan keyin taʼminotchi taʼmirlaringizni qabul qiladi va sizga sotuv hujjatlarini yubora oladi. Hisobotlar sizniki boʻlib qoladi.',
                'Ventoryda boʻlmagan ustaxona: uni <b>Ventorydan tashqaridagi taʼminotchi</b> boʻlimida qoʻshing va taʼmir bosqichlarini oʻzingiz belgilang.',
                '<b>Servis arizalari</b> sahifasida <b>Yangi soʻrov</b> tugmasini bosing: seriya raqami, taʼminotchi va nosozlik. Taʼminotchi narx yuborsa, uni <b>Sizni kutmoqda</b> boʻlimida tasdiqlang. Qurilma qaytganda <b>Qurilma qaytdi</b> boʻlimida qayerga borishini tanlang: oʻsha filial va joy, ombor yoki hisobdan chiqarish.',
            ],
            'tip' => 'Taʼmirga yuborilgan qurilma qaytgunicha omborda «servisda» deb koʻrinadi; soʻrov tarixida har bir bosqichni kim va qachon bajargani koʻrinadi.',
        ],
        'parts' => [
            'title' => '11. Ehtiyot qismlar',
            'steps' => [
                '<b>Modellar katalogi</b>da <b>Model qoʻshish</b>ni bosing va <b>Turi</b>: <b>Ehtiyot qism</b>ni tanlang. <b>Mos toifa</b> — u mos keladigan uskuna toifasi (kichik toifalar bilan); narx, kafolat va minimumni kiriting.',
                'Ehtiyot qismlarni qurilmalar kabi <b>Kirim hujjatlari</b> orqali qabul qiling: qism uchun <b>Qatorlar qoʻshish</b>. Har bir birlik inventar raqam (ULID) oladi; seriya raqami ixtiyoriy. Birliklar <b>Qurilmalar</b>da koʻrinadi.',
                'Qurilma sahifasida <b>Ehtiyot qismni almashtirish</b>ni bosing: birlikni <b>Ombordan</b> tanlang va olingan qism bilan <b>Uni nima qilamiz</b>ni belgilang (omborga nosoz sifatida yoki hisobdan chiqarish).',
                '<b>Ehtiyot qism almashtirish</b> har bir almashtirishni narxi bilan koʻrsatadi. Kafolati tugayotgan qismlarni koʻrish uchun <b>Kafolat 30 kun ichida tugaydi</b>ni belgilang.',
            ],
            'tip' => '<b>Taʼminotchilar</b> sahifasida <b>Bizning ehtiyot qismlardan foydalanishi mumkin</b>ni belgilang: ulangan taʼminotchi qurilmalaringizni taʼmirlashda omboringizdan qism olishi mumkin boʻladi.',
        ],
        'tickets' => [
            'title' => '12. Tiketlar',
            'steps' => [
                'Filiallar <b>Tiketlar</b> orqali yordam soʻraydi: <b>Yangi tiket</b> tugmasini bosing va <b>Turi</b>ni tanlang: qurilma muammosi (seriya yoki inventar raqami), sarf materiallari yoki yangi uskuna, miqdori bilan. Qurilma sahifasidagi <b>Muammo haqida xabar berish</b> ham shu formani ochadi.',
                'Tiketlar bilan omborchilar, texniklar va administratorlar ishlaydi. Masʼul boʻlish uchun <b>Masʼuliyatni olish</b> tugmasini bosing yoki xodimni tanlab <b>Tayinlash</b>ni bosing. <b>Meniki</b> va <b>Masʼulsiz</b> yorliqlari eʼtibor talab qiladiganlarni koʻrsatadi. Yangi tiket filialga xizmat qiluvchi omborning masʼul shaxsiga boradi (filialdagi <b>Xizmat qiluvchi ombor</b>).',
                'Tiketni uning sahifasida yakunlang: <b>Berish va yopish</b> sarf materiallari yoki qurilmalarni ombordan filialga beradi; buzilgan qurilma uchun <b>Ehtiyot qismni almashtirish</b> yoki <b>Taʼminotchiga yuborish</b> (tiket taʼmirni kutadi).',
                'Holatlar: Yangi → Ishda → Kutilmoqda → Bajarildi yoki sababi bilan Rad etildi; yopilgan tiketni qayta ochish mumkin. <b>Tarix</b> kim ochgani, olgani, tayinlagani, izoh yozgani va oʻzgartirganini vaqti bilan saqlaydi.',
            ],
            'tip' => 'Filial xodimlari faqat oʻz filiallari tiketlarini koʻradi. QR yorliqlarni <b>Yorliqlarni chop etish</b> bilan chop eting (Qurilmalar, Modellar katalogi va Kirim hujjatlarida): uni skanerlash sahifani ochadi, u yerda filialdagi har kim tizimga kirmasdan soʻrov yuborishi mumkin.',
        ],
        'handover' => [
            'title' => '13. Topshirish va xodimlar',
            'steps' => [
                '<b>Xodimlar</b> sahifasini oching: barcha foydalanuvchilar u yerda bor. Kirish huquqisiz xodimlar (kassir, qorovul) uchun <b>Xodim qoʻshish</b> tugmasini bosing: ism, <b>Lavozim</b> va <b>Ish joyi</b>.',
                '<b>Topshirish</b> sahifasini oching va tanlang: <b>Berish</b> (ombordan), <b>Boshqa xodimga oʻtkazish</b> (shu filialda) yoki <b>Qaytarib olish</b> (omborga). Xodimni tanlang, qurilmalarni skanerlang va <b>Saqlash</b> tugmasini bosing: qurilmalar darhol koʻchadi.',
                'Xodimning tasdigʻi kerakmi? Egasi <b>Kompaniya profili</b>da <b>Topshirishni beyjik bilan tasdiqlash</b>ni belgilaydi. Shunda hujjat beyjikni kutadi: uni qabul qiluvchi, <b>Qaytarib olish</b>da esa qaytaruvchi skanerlaydi. Ungacha qurilmalar band; <b>Topshirishni bekor qilish</b> ularni boʻshatadi.',
                'Beyjiklar uchun xodimlarni belgilab, <b>Beyjiklarni chop etish</b> tugmasini bosing. Beyjikda QR-kod va shtrix-kod bor. Kompaniyada shtrix-kodli kartalar bor boʻlsa, kartani <b>Beyjik kodi</b> maydoniga skanerlang. Beyjik yoʻqolsa, <b>Yangi beyjik kodi</b> tugmasini bosing.',
                'Xodim ketyaptimi? <b>Xodimlar</b> sahifasida uning qurilmalari yonidagi <b>Qaytarib olish</b> havolasini bosing, soʻng uni faolsizlantiring.',
            ],
            'tip' => 'Beyjik imzo oʻrnida: beyjik kodlarini faqat egasi va administratorlar koʻradi va chop etadi. Beyjik yoʻqolsa, shu kuniyoq yangi kod yarating.',
        ],
        'language' => [
            'title' => '14. Til',
            'steps' => [
                'Tilni oʻng yuqorida tanlang: Oʻzbekcha, English, Русский, Қазақша yoki Тоҷикӣ. Ventory uni hisobingizda saqlaydi; standart til — oʻzbekcha. <b>Foydalanuvchilar va rollar</b> sahifasida har bir xodimning tilini belgilash mumkin.',
                'Mobil ilova telefon tilidan foydalanadi.',
            ],
            'tip' => null,
        ],
        'mobile' => [
            'title' => '15. Mobil ilova',
            'steps' => [
                'Ventory mobil ilovasi chiqqanda, unga oʻsha e-pochta va parol bilan kiring.',
                'Har bir telefon alohida kiradi. «Profil» yorligʻidagi <b>Chiqish</b> faqat shu telefondan chiqaradi.',
                'Kompaniya tasdiqlanmaguncha ilova profilni toʻldirishni eslatib turadi.',
            ],
            'tip' => null,
        ],
        'security' => [
            'title' => '16. Xavfsizlik',
            'steps' => [
                'Boshqa joyda ishlatmaydigan paroldan foydalaning.',
                'Ketgan xodimlarni oʻsha kuniyoq oʻchiring.',
                'Parolni unutsangiz, kirish sahifasida «Parolni unutdingizmi?»ni bosing.',
            ],
            'tip' => null,
        ],
        'support' => [
            'title' => '17. Ventory’ga yozish',
            'steps' => [
                'Istalgan sahifa tepasidagi <b>Ventory’ga yozish</b> tugmasini bosing va savol, muammo yoki gʻoyangizni yozing. Buni jamoangizning har bir aʼzosi qila oladi.',
                'Javob menyudagi <b>Ventory’ga xabarlar</b> sahifasiga keladi; yonidagi raqam oʻqilmagan javobni bildiradi. Siz butun kompaniyaning murojaatlarini koʻrasiz, boshqa xodimlar faqat oʻzlarinikini.',
            ],
            'tip' => null,
        ],
        'sales' => [
            'title' => '18. Sotuv va xaridlar',
            'steps' => [
                'Taʼminotchi va mijoz sotuvni Ventory ichida rasmiylashtirishi mumkin; ikkalasi ham tasdiqlangan kompaniya boʻlishi kerak. Sotish uchun avval Ventory <b>Kompaniya profili</b>dagi <b>Sotamiz</b>ni tasdiqlaydi («20. Sotish va servis»ga qarang).',
                'Sotish: mahsulotlaringizni <b>Modellar katalogi</b> va <b>Sarf materiallari</b>ga qoʻshing; har bir modelni <b>Texnik parametrlar</b> maydonida tasvirlang, mijozlaringiz uni sotuvda koʻradi. Qurilmalarni qabul qilmaysiz: seriya raqamlarini sotuvning oʻzida kiriting. <b>Sotuv hujjatlari</b>ni oching, <b>Yangi sotuv</b> tugmasini bosing va <b>Mijoz</b>ni tanlang: roʻyxatda faqat sizga ulangan kompaniyalar bor (<b>Kompaniyalar</b> sahifasida <b>Ulanish</b>, keyin siz qabul qilasiz).',
                'Model va sonini qoʻshing, har bir qatorda <b>Seriya raqamlari</b>ni bosib, ularni skanerlang. Sarf materiallarini soni bilan qoʻshing. <b>Mijozga yuborish</b>ni bosing; mijoz javob bermaguncha <b>Sotuvni qaytarib olish</b> uni yana qoralama qiladi.',
                'Tenderlar: <b>Tenderlar</b>da <b>Yangi tender</b>ni bosing (yoki <b>Modellar katalogi</b> yoki <b>Sarf materiallari</b>da pozitsiyalarni belgilab <b>Tender yaratish</b>ni bosing). Kerakli modellar va sarf materiallarini yozing, oʻrnatilgan qurilmalar uchun <b>Xizmatlar</b>ni (texnik xizmat, taʼmir) muddati bilan belgilang, <b>Tender shartlari</b>ni yozing, taʼminotchilarni belgilang va <b>Taʼminotchilarga yuborish</b>ni bosing. Har bir taʼminotchi oʻzining <b>Tenderlar</b> boʻlimida oʻz mahsulotlari va QQS bilan ikki narx bilan javob beradi: u taklif qilgan barcha qatorlarni olsangiz — biri, ayrimlarini olsangiz — ikkinchisi; soʻralganidan boshqa model <b>oʻrinbosar</b> deb belgilanadi. Tenderni ochib takliflarni yonma-yon solishtiring, har bir qatorda bitta taʼminotchi ostida <b>Tanlash</b>ni va <b>Tanlangan qatorlarni qabul qilish</b>ni bosing. Tanlangan xizmatlar darhol servis shartnomasiga aylanadi; tovarlar uchun taʼminotchi <b>Sotuv yaratish</b>ni bosadi, seriya raqamlarini kiritadi va sizga yuboradi. Sotuv qabul qilingach, taʼminotchini <b>Kompaniyalar</b>da (<b>Reyting</b>) baholashingiz mumkin: 1–5 yulduz va boshqa xaridorlar koʻradigan izoh. Saytdagi <b>Ochiq tenderlar</b> sahifasida kompaniya nomisiz eʼlon qilish uchun <b>Istalgan yetkazib beruvchi (ochiq tender)</b> ni tanlang: istalgan tasdiqlangan yetkazib beruvchi javob bera oladi, siz tanlagani sizga ulanadi.',
                'Xarid: <b>Kiruvchi sotuvlar</b>ni oching; menyudagi raqam sizni kutayotgan sotuvni bildiradi. Seriya raqamlarini tekshiring, omborni va har bir qator qaysi pozitsiyangiz ekanini tanlang, soʻng <b>Qabul qilish</b>ni bosing. Kirim hujjatlari oʻzi yaratiladi va oʻtkaziladi. Har bir yangi sotuv haqida Telegramda xabar olish uchun shu sahifada <b>Telegramni ulash</b>ni bosing.',
                'Xato bormi? Sababini yozing va <b>Rad etish</b>ni bosing. Sotuvchi hujjatni tuzatib, qayta yuboradi.',
            ],
            'tip' => 'Qabul qilish yakuniy: kirimni qoralamaga qaytarib boʻlmaydi. Avval seriya raqamlarini kelgan yuk bilan solishtiring.',
        ],
        'market' => [
            'title' => '19. Marketpleys',
            'steps' => [
                'Sotish: <b>Modellar katalogi</b> yoki <b>Sarf materiallari</b>da mahsulotni oching va <b>Marketpleysda koʻrsatish</b> belgisini qoʻying. Boshqa kompaniyalar uni kategoriya boʻyicha topadi; ular nomi, kategoriyasi, brendi va <b>Texnik parametrlar</b>ini, kompaniyangiz nomi, hududi va reytingini koʻradi, narx va qoldiqni hech qachon koʻrmaydi.',
                'Birinchi mahsulotingizdan boshlab :months oy bepul, keyin oyiga :fee soʻm. <b>Marketpleys</b> mahsulotlaringiz qachongacha koʻrinishini koʻrsatadi. Toʻlash uchun <b>Ventory’ga yozish</b>dan foydalaning; muddat tugasa, toʻlaguningizcha mahsulotlaringiz yashiriladi (belgi saqlanadi).',
                'Xarid: <b>Marketpleys</b>ni oching (<b>Hamkorlar</b> boʻlimida), <b>Uskunalar</b> yoki <b>Sarf materiallari</b> va kategoriyani tanlang yoki qidiring. <b>Narx soʻrash</b>ni bosing: shu mahsulot va shu sotuvchi tanlangan tender ochiladi; miqdorni kiriting va <b>Taʼminotchilarga yuborish</b>ni bosing.',
                'Ochiq sayt (tizimga kirmasdan ochiladigan manzil) ham mehmonlarga tasdiqlangan sotuvchilarni koʻrsatadi: <b>Marketpleys</b>da joylangan mahsulotlaringiz, <b>Sotuvchilar</b>da kompaniya nomi, logotipi, hududi va reytingi. Mehmon telefon, e-pochta, narx va qoldiqni hech qachon koʻrmaydi. <b>Kompaniya profili</b>dagi <b>Kompaniyamni boshqa kompaniyalardan yashirish</b> sizni u yerdan ham olib tashlaydi.',
            ],
            'tip' => 'Narxlarni solishtirish uchun shu tenderga boshqa taʼminotchilarni ham qoʻshishingiz mumkin.',
        ],
        'supply' => [
            'title' => '20. Sotish va servis',
            'steps' => [
                'Har bir kompaniya oʻz uskunalarini boshqaradi va xarid qiladi. Boshqa kompaniyalar uchun ishlash uchun <b>Kompaniya profili</b>ni oching va <b>Boshqa kompaniyalar uchun nima qilamiz</b> ostida <b>Sotamiz</b>, <b>Servis xizmati koʻrsatamiz</b> yoki ikkalasini belgilang, soʻng <b>Saqlash</b>ni bosing.',
                'Har bir belgi Ventory’ga soʻrov boʻlib boradi va <b>Tasdiq kutilmoqda</b> deb koʻrinadi. Ventory tasdiqlagach (<b>Tasdiqlangan</b>): <b>Sotamiz</b> bilan <b>Marketpleys</b>ga mahsulot qoʻyasiz, <b>Takliflar</b>da tenderlarga javob berasiz va <b>Sotuv hujjatlari</b>ni yuborasiz; <b>Servis xizmati koʻrsatamiz</b> bilan <b>Taʼmirlash arizalari</b>ni olasiz va servis shartnomalarini taklif qilasiz. Tasdiqlangan kompaniyalarni boshqalar <b>Taʼminotchilar</b>da topadi.',
                'Ventory soʻrovni rad etsa, sababi belgi ostida koʻrinadi: tuzating va qayta soʻrash uchun yana belgilang. Darhol toʻxtatish uchun belgini olib tashlang; Marketpleysdagi mahsulotlaringiz yashiriladi.',
            ],
            'tip' => 'Tasdiqlanguncha ham xarid qilasiz: tenderlar, Kiruvchi sotuvlar va Marketpleys avvalgidek ishlaydi.',
        ],
    ],
];
