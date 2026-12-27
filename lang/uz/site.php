<?php

return [
    'nav' => ['projects' => 'Loyihalar', 'apartments' => 'Kvartiralar', 'steps' => 'Qanday sotib olish', 'contacts' => 'Aloqa', 'menu' => 'Menyu', 'skip' => 'Asosiy qismga oʻtish', 'language' => 'Sayt tili'],
    'hero' => [
        'title' => 'Kvartirani uyning oʻzidan tanlang',
        'text' => 'Modelda har bir kvartira koʻrinadi: qavati, maydoni, narxi va hozir boʻshligi.',
        'choose' => 'Kvartira tanlash',
        'request' => 'Ariza qoldirish',
        'lights' => 'Chiroq boʻsh kvartiralarda yonmoqda',
        'count' => '{0} Hozir boʻsh kvartira yoʻq.|[1,*] Hozir ular :count ta.',
        'hover' => 'Maydon va narxni koʻrish uchun kursorni derazaga olib boring.',
        'empty' => 'Loyihalarimiz tez orada shu yerda paydo boʻladi.',
        'model' => '3D model: :name',
    ],
    'projects' => ['title' => 'Loyihalarimiz', 'open' => 'Loyihani ochish', 'facade' => 'Har bir katak — kvartira. Boʻyalganlari boʻsh.'],
    'facts' => ['free' => 'Boʻsh kvartiralar', 'price' => 'Boshlangʻich narx', 'blocks' => 'Bloklar', 'floors' => 'Qavatlar', 'completion' => 'Topshirish muddati', 'quarter' => ':year-yil, :q-chorak', 'address' => 'Manzil', 'map' => 'Xaritada koʻrish'],
    'rooms' => [
        'title' => 'Sizga nechta xona kerak?', 'item' => ':rooms xonali', 'area' => ':min–:max m²', 'area_one' => ':min m²', 'from' => ':pricedan', 'on_request' => 'narx soʻrov boʻyicha',
        'count' => ':count ta boʻsh',
    ],
    'layouts' => ['item' => ':rooms xonali', 'title' => 'Kvartiralar oʻlchami', 'text' => 'Oʻlchamlar metrda. Hammasi bir xil masshtabda, koʻz bilan solishtirish mumkin.', 'count' => 'Shundaydan :count ta boʻsh', 'show' => 'Uyda koʻrsatish'],
    'steps' => [
        'title' => 'Kvartirani qanday sotib olish mumkin',
        'items' => [
            ['Kvartirani tanlang', 'Modelda, qavat rejasida yoki roʻyxatda. Narx va mavjudlik sotuv tizimidan olinadi.'],
            ['Ariza qoldiring', 'Menejer qoʻngʻiroq qiladi, savollarga javob beradi va uchrashuvni kelishadi.'],
            ['Band qiling', 'Kvartira siz uchun :days band qilinadi. Boshqalar uni band deb koʻradi.'],
            ['Shartnoma imzolang', 'Menejer hujjatlarni tayyorlaydi. Rasmiylashtirish paytida band qilish bekor boʻlmaydi.'],
        ],
        'days' => ':count kunga',
    ],
    'form' => [
        'title' => 'Kvartirani birga tanlaymiz', 'text' => 'Telefon raqamingizni qoldiring. Menejer qoʻngʻiroq qilib, savollarga javob beradi.', 'unit_title' => 'Xona uchun ariza', 'unit_text' => 'Menejer qoʻngʻiroq qilib, shu xona haqida aytib beradi.',
        'name' => 'Ism', 'phone' => 'Telefon', 'message' => 'Savol yoki istak', 'optional' => 'ixtiyoriy',
        'submit' => 'Arizani yuborish', 'sending' => 'Yuborilmoqda…', 'sent' => 'Ariza yuborildi. Sizga qoʻngʻiroq qilamiz.',
        'name_error' => 'Ismingizni kiriting', 'phone_error' => 'Telefonni toʻliq kiriting, masalan +998 90 123 45 67', 'failed' => 'Ariza yuborilmadi. Internetni tekshirib, qayta urinib koʻring.', 'many' => 'Urinishlar juda koʻp. Bir daqiqa kutib, qayta yuboring.', 'close' => 'Yopish',
    ],
    'search' => [
        'title' => 'Parametrlar boʻyicha tanlash', 'text' => 'Bu yerda faqat boʻsh xonalar. Narxlar sotuv tizimidan olinadi.', 'project' => 'Loyiha',
        'price_to' => 'Narxi, gacha', 'currency' => 'Valyuta', 'unit' => ['UZS' => 'mln soʻm', 'USD' => '$'],
        'sort' => 'Avval', 'sorts' => ['price' => 'arzonlari', '-price' => 'qimmatlari', 'area' => 'kichiklari', '-area' => 'kattalari'],
        'more' => 'Maydon va qavat', 'from' => 'dan', 'to' => 'gacha', 'submit' => 'Koʻrsatish', 'reset' => 'Filtrlarni tozalash', 'results' => 'Topilgan xonalar',
        'count' => '{0} Hech narsa topilmadi|[1,*] :count ta topildi',
        'empty' => 'Narxni oshiring yoki shartlarning bir qismini olib tashlang. Yoki ariza qoldiring, menejer variantlarni taklif qiladi.',
        'pages' => 'Sahifalar', 'page' => ':page / :total', 'prev' => 'Orqaga', 'next' => 'Keyingi',
    ],
    'unit' => [
        'place' => ':block blok, :floor-qavat', 'floor' => ':floor / :total', 'living' => 'Yashash maydoni', 'per_meter' => '1 m² narxi :price', 'path' => 'Boʻlimlar',
        'taken' => 'Bu xonani hozir sotib olib boʻlmaydi. Quyida shunga oʻxshash boʻsh xonalar.', 'similar' => 'Oʻxshash boʻsh xonalar', 'this' => 'shu xona', 'more' => 'Xona sahifasi',
        'drawing' => 'Xona konturi: :width × :depth m', 'drawing_note' => 'Kontur va oʻlchamlar metrda', 'drawing_rooms' => 'Xonalar, maydoni m² da va oʻlchamlari metrda',
        'on_floor' => ':floor-qavat rejasi', 'on_floor_text' => 'Sariq rangda shu xona, yashil rangda boʻsh xonalar. Boʻsh xonani bosish mumkin.',
    ],
    'views' => ['title' => 'Uy qanday koʻrinishi mumkin', 'text' => 'Qavatlar rejasi asosidagi kompyuter vizualizatsiyasi. Fasad pardozi va hovli namuna sifatida berilgan.', 'day' => 'Koʻcha tomondan', 'air' => 'Yuqoridan', 'evening' => 'Kechqurun'],
    'photos' => ['title' => 'Bu qanday koʻrinishi mumkin', 'text' => 'Shu rejaning kompyuter vizualizatsiyasi. Pardoz, mebel va derazadan koʻrinish namuna sifatida berilgan.', 'alt' => ':room, vizualizatsiya'],
    'model' => ['title' => 'Kvartira 3D koʻrinishda', 'text' => 'Maketni aylantiring va xonani bosing. Devorlar 1,5 m balandlikda kesilgan, mebel namuna sifatida koʻrsatilgan.', 'loading' => 'Maket yuklanmoqda…', 'top' => 'Yuqoridan'],
    'contacts' => ['text' => 'Kvartira, narx yoki uchrashuv haqida savol bering.', 'office' => 'Sotuv boʻlimi'],
    'zoom_in' => 'Yaqinlashtirish', 'zoom_out' => 'Uzoqlashtirish',
];
