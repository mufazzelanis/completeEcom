<?php

/*
 * SEO content written from the site's own Google Search Console data (Dec 2026):
 *  - keyword pages for the topics Google already shows Mitavin for, but on page 3–7
 *  - full descriptions for product pages Google crawled and left out as too thin
 *  - FAQs for product pages sitting at Google position 5–20 (one push from page 1)
 * Applied by the 2026_12_09_110000_apply_gsc_seo_content migration — only where the live
 * page is still thin / empty, so nothing an admin has written since is overwritten.
 */

$deliveryFaq = ['How fast is delivery in Bangladesh?', 'Inside Dhaka delivery usually takes 1–3 days and outside Dhaka 2–5 days. You can pay cash on delivery.'];
$originalFaq = fn (string $name) => ["Is the {$name} sold by Mitavin original?", "Yes. Mitavin sells only original, imported products sourced from trusted suppliers — never copies or local refills. If anything arrives damaged or not as described, you can return it within 7 days."];
$doctorFaq = fn (string $name) => ["Do I need a doctor's advice before using {$name}?", "Yes. {$name} is a medicine — use it only as prescribed by your doctor, and follow the dose and duration they give you. Read the leaflet inside the pack before use."];

return [

    /* ───────────────────────── Keyword pages ───────────────────────── */
    'collections' => [
        [
            'title' => 'Best Eye Cream in Bangladesh',
            'slug' => 'best-eye-cream-in-bangladesh',
            'focus_keyword' => 'eye cream in Bangladesh',
            'meta_description' => 'Buy original eye creams in Bangladesh — CeraVe, Aveeno, The Body Shop & more for dark circles, puffiness and fine lines. Cash on delivery across BD.',
            'rule_search' => 'eye cream, eye repair, eye gel, eye contour, eye serum, -remover, -makeup, -make-up',
            'intro' => <<<'HTML'
<p>Looking for the best <strong>eye cream in Bangladesh</strong>? Here are original, imported eye creams from brands like CeraVe, Aveeno, Garnier and The Body Shop — for dark circles, puffiness, dryness and early fine lines. Order online and pay cash on delivery anywhere in Bangladesh.</p>
HTML,
            'content' => <<<'HTML'
<h2>Why use a separate eye cream?</h2>
<p>The skin around your eyes is thinner than the rest of your face and has fewer oil glands, so it dries out faster and shows tiredness first. A regular face moisturiser is often too heavy there and can cause milia (tiny white bumps). An eye cream is made lighter, gentler and fragrance-light for this delicate area, and it usually targets one or more specific concerns.</p>

<h2>How to choose the right eye cream</h2>
<ul>
<li><strong>Dark circles:</strong> look for niacinamide, vitamin C or caffeine. They help brighten and even out the under-eye area over a few weeks of daily use.</li>
<li><strong>Puffiness in the morning:</strong> a cooling gel texture with caffeine works best. Keep it in the fridge for an extra de-puffing effect.</li>
<li><strong>Dryness and fine lines:</strong> choose a richer cream with ceramides, hyaluronic acid or peptides — for example CeraVe Eye Repair Cream, which combines ceramides with hyaluronic acid.</li>
<li><strong>Sensitive skin:</strong> pick a fragrance-free formula that is ophthalmologist-tested.</li>
</ul>

<h2>Eye cream price in Bangladesh</h2>
<p>Most original imported eye creams in Bangladesh cost between ৳1,000 and ৳4,000 depending on the brand and size (usually 14–20 ml). A small tube lasts two to three months with daily use, because you only need a rice-grain amount for both eyes.</p>

<h2>How to spot a fake eye cream</h2>
<p>Cheap "imported" eye creams sold online are often copies. Check for a sealed tube or box, a clear batch number and expiry date, and the importer's sticker. At Mitavin every product is original and sourced from trusted suppliers — if anything arrives damaged or not as described, you can return it within 7 days.</p>

<h2>How to apply eye cream</h2>
<p>Use it morning and night after cleansing. Take a rice-grain amount, dot it along the orbital bone (not too close to the lash line) and gently tap it in with your ring finger — never rub or pull the skin. In the morning, follow with sunscreen, because daily sun exposure is one of the main causes of dark circles and lines around the eyes.</p>
HTML,
            'faqs' => [
                ['Which eye cream is best for dark circles?', 'Choose an eye cream with niacinamide, vitamin C or caffeine and use it every morning and night for at least 6–8 weeks. Good sleep, sunscreen and drinking enough water help too.'],
                ['At what age should I start using eye cream?', 'Most people start in their mid-20s, when the under-eye skin begins to get drier. You can start earlier if you already have dryness or dark circles.'],
                ['Can I use my face moisturiser around the eyes?', 'You can if it is fragrance-free and light, but many face creams are too heavy for the thin under-eye skin and can cause milia. An eye cream is safer and more targeted.'],
                ['Do you deliver eye creams outside Dhaka?', 'Yes. Inside Dhaka delivery usually takes 1–3 days and outside Dhaka 2–5 days, with cash on delivery.'],
            ],
        ],
        [
            'title' => 'Best Lip Balm in Bangladesh',
            'slug' => 'best-lip-balm-in-bangladesh',
            'focus_keyword' => 'lip balm price in Bangladesh',
            'meta_description' => 'Original lip balms in Bangladesh — Noreva, Nivea, Vaseline & Bioderma for dry, chapped lips. Check lip balm price in Bangladesh and order with cash on delivery.',
            'rule_search' => 'lip balm, lip care, lip therapy, lip moisturizer, chapstick, stick levres',
            'intro' => <<<'HTML'
<p>Dry, cracked lips in winter or under the AC? Compare the best original lip balms and their <strong>lip balm price in Bangladesh</strong> — Noreva Aquareva, Nivea Lip Care, Vaseline Lip Therapy, Bioderma Atoderm and more. Every product is imported and original, with cash on delivery across Bangladesh.</p>
HTML,
            'content' => <<<'HTML'
<h2>Why lips get dry so quickly</h2>
<p>Lips have no oil glands of their own and a very thin outer layer, so they lose moisture faster than any other skin. Dry winter air, air-conditioning, sun, licking your lips and some toothpastes all make it worse. A good lip balm works by sealing moisture in and protecting the lips from the air.</p>

<h2>How to choose the right lip balm</h2>
<ul>
<li><strong>Very dry or cracked lips:</strong> pick a rich balm with shea butter, petrolatum or ceramides — for example Noreva Aquareva Lip Balm or Bioderma Atoderm Lip Stick, made for very dry lips.</li>
<li><strong>Everyday care:</strong> a light stick such as Nivea Lip Care Original keeps lips soft without feeling heavy.</li>
<li><strong>Outdoors and in the sun:</strong> choose a balm with SPF 15 or higher, like Nivea Hydro Care SPF 15 — lips burn and darken in the sun too.</li>
<li><strong>A hint of colour:</strong> tinted balms such as Vaseline Lip Therapy Rosy Lips moisturise and add a soft natural tint.</li>
<li><strong>Sensitive lips:</strong> avoid strong flavours, menthol and camphor if your lips sting or peel.</li>
</ul>

<h2>Lip balm price in Bangladesh</h2>
<p>Original imported lip balms in Bangladesh usually cost between ৳250 and ৳1,200. Drugstore sticks like Nivea and Vaseline are at the lower end; pharmacy brands from France such as Noreva and Bioderma cost a little more but are made for very dry, sensitive lips.</p>

<h2>How to use lip balm for the best results</h2>
<p>Apply a thin layer whenever your lips feel dry, and a thicker layer before bed so it can work overnight. Don't peel dry skin off — gently exfoliate once a week with a soft toothbrush or a sugar scrub instead. Drink enough water, and stop licking your lips: saliva evaporates and leaves them drier than before.</p>

<h2>Buy original lip balm online</h2>
<p>Lip care is one of the most copied product types in Bangladesh. Mitavin sells only original, imported lip balms with clear batch and expiry details, and you can return any item that arrives damaged within 7 days.</p>
HTML,
            'faqs' => [
                ['Which lip balm is best for dry, chapped lips?', 'For very dry or cracked lips choose a rich balm with shea butter, petrolatum or ceramides, such as Noreva Aquareva or Bioderma Atoderm. Apply it often during the day and a thick layer at night.'],
                ['Can lip balm lighten dark lips?', 'A lip balm keeps lips healthy and stops them getting darker from dryness and sun, especially one with SPF. Dark lips caused by smoking or genetics need more than a balm.'],
                ['How often should I apply lip balm?', 'Whenever your lips feel dry — usually 3–5 times a day — plus once before bed. Reapply after eating or drinking.'],
                ['Is the lip balm original?', 'Yes. Mitavin sells only original imported products. If anything arrives damaged or not as described you can return it within 7 days.'],
            ],
        ],
        [
            'title' => 'Best Sunscreen in Bangladesh',
            'slug' => 'best-sunscreen-in-bangladesh',
            'focus_keyword' => 'sunscreen price in Bangladesh',
            'meta_description' => 'Original sunscreens in Bangladesh — SPF 50 for oily, dry & sensitive skin and kids. Compare sunscreen price in Bangladesh and buy with cash on delivery.',
            'rule_search' => 'sunscreen, sunblock, sun block, sun cream, sun milk, sun gel, sun fluid, spf50, spf 50',
            'intro' => <<<'HTML'
<p>Find the right <strong>sunscreen in Bangladesh</strong> for your skin — original SPF 30 and SPF 50 sunscreens from Aveeno, CeraVe, Ethisun, Isis Pharma, Maxiblock and more, for oily, dry and sensitive skin, and for babies and kids. Compare the sunscreen price in Bangladesh and order with cash on delivery.</p>
HTML,
            'content' => <<<'HTML'
<h2>Why you need sunscreen every day in Bangladesh</h2>
<p>Bangladesh gets strong sun almost all year, and UV rays reach your skin even on cloudy days and through windows. Daily sun exposure is the main cause of tanning, dark spots, uneven skin tone and early wrinkles. A broad-spectrum sunscreen protects against both UVA (ageing and pigmentation) and UVB (burning) rays.</p>

<h2>How to choose the right sunscreen</h2>
<ul>
<li><strong>SPF:</strong> SPF 30 blocks about 97% of UVB rays, SPF 50 about 98%. For daily life in Bangladesh, SPF 50 with "broad spectrum" or PA+++ on the label is a safe choice.</li>
<li><strong>Oily or acne-prone skin:</strong> choose a gel or fluid that is labelled non-comedogenic or oil-free, such as Ethisun or a mattifying fluid.</li>
<li><strong>Dry skin:</strong> a moisturising sunscreen lotion with ceramides or hyaluronic acid, such as CeraVe moisturising lotion with SPF.</li>
<li><strong>Sensitive skin, babies and kids:</strong> a mineral (zinc oxide) sunscreen like Aveeno Baby or Kids Continuous Protection SPF 50 is the gentlest option.</li>
<li><strong>Pigmentation and melasma:</strong> look for a tinted sunscreen or one with antioxidants, and reapply often.</li>
</ul>

<h2>Sunscreen price in Bangladesh</h2>
<p>Original imported sunscreens in Bangladesh usually cost between ৳800 and ৳3,500, depending on the brand and size. Larger family-size tubes work out cheaper per use if the whole family applies sunscreen daily.</p>

<h2>How to apply sunscreen correctly</h2>
<p>Use about two finger-lengths of sunscreen for the face and neck, applied as the last step of your morning routine, 15 minutes before going out. Reapply every 2–3 hours when you are outside, and after sweating or washing your face. Most people apply too little — that is the most common reason sunscreen "doesn't work".</p>

<h2>Original sunscreen, delivered</h2>
<p>Fake sunscreens give a false sense of protection. Mitavin sells only original imported sunscreens with clear batch and expiry details, with cash on delivery and 7-day returns.</p>
HTML,
            'faqs' => [
                ['Which sunscreen is best for oily skin in Bangladesh?', 'Choose a broad-spectrum SPF 50 gel or fluid labelled oil-free or non-comedogenic. It controls shine and will not clog pores in the humid weather.'],
                ['Should I use SPF 30 or SPF 50?', 'For daily use in Bangladesh, SPF 50 broad spectrum is recommended because the sun is strong almost all year. Applying enough and reapplying matters more than the number.'],
                ['Do I need sunscreen indoors?', 'If you sit near windows or go out even for a short time, yes — UVA rays pass through glass. One morning application is usually enough on indoor days.'],
                ['Is sunscreen safe for babies?', 'For babies over 6 months, use a mineral (zinc oxide) sunscreen made for babies, such as Aveeno Baby Continuous Protection SPF 50. Keep babies under 6 months out of direct sun.'],
            ],
        ],
        [
            'title' => 'Best Baby Cream for Very Dry Skin',
            'slug' => 'best-baby-cream-for-dry-skin',
            'focus_keyword' => 'baby cream for dry skin',
            'meta_description' => 'Gentle, original baby creams & emollients for very dry, eczema-prone skin — Aveeno Baby, CeraVe Baby & more. Buy in Bangladesh with cash on delivery.',
            'rule_search' => 'baby eczema, baby emollient, baby moisturizing, baby moisturising, baby lotion, baby cream, baby soothing relief, baby daily moisture, -wash, -shampoo, -mosquito, -sunscreen, -conditioner, -oil, -nappy, -diaper',
            'intro' => <<<'HTML'
<p>Your baby's skin is dry, rough or patchy? Here are the best <strong>baby creams for dry skin</strong> — gentle, fragrance-free emollients and moisturisers from Aveeno Baby, CeraVe Baby and other trusted brands, including options for eczema-prone skin. All original and imported, with cash on delivery across Bangladesh.</p>
HTML,
            'content' => <<<'HTML'
<h2>Why baby skin gets so dry</h2>
<p>A baby's skin is much thinner than an adult's and loses water quickly. Frequent baths, soap, dry winter air, air-conditioning and fans all strip away moisture. Some babies also have eczema-prone skin, which shows up as dry, rough, red or itchy patches on the cheeks, arms, legs and folds.</p>

<h2>Emollient, cream or lotion — which one?</h2>
<ul>
<li><strong>Lotion:</strong> light and quick to spread — good for normal baby skin in warm weather.</li>
<li><strong>Cream:</strong> thicker and more moisturising — best for dry skin and for winter.</li>
<li><strong>Emollient / eczema cream:</strong> the richest option, designed to repair the skin barrier on very dry or eczema-prone skin. Look for colloidal oatmeal or ceramides, such as Aveeno Baby Eczema Therapy or CeraVe Baby Moisturizing Cream.</li>
</ul>

<h2>What to look for on the label</h2>
<ul>
<li>Fragrance-free and paraben-free</li>
<li>Colloidal oatmeal, ceramides, shea butter or glycerin</li>
<li>"Paediatrician tested" or "suitable from birth"</li>
<li>Avoid products with alcohol, strong perfume or essential oils on dry, irritated skin</li>
</ul>

<h2>A simple routine for very dry baby skin</h2>
<p>Keep baths short (5–10 minutes) in lukewarm water and use a gentle, soap-free baby wash. Pat the skin dry — don't rub — and apply the cream within three minutes, while the skin is still a little damp, to lock in water. Apply again once or twice a day on dry areas. Dress your baby in soft cotton and keep the room from getting too dry.</p>

<h2>When to see a doctor</h2>
<p>See a paediatrician if the skin is cracked, bleeding, oozing, very itchy or not improving after two weeks of regular moisturising. These can be signs of eczema or an infection that needs treatment.</p>
HTML,
            'faqs' => [
                ['Which cream is best for a baby with very dry skin?', 'A fragrance-free emollient with colloidal oatmeal or ceramides, such as Aveeno Baby Eczema Therapy or CeraVe Baby Moisturizing Cream, applied right after the bath and once or twice more during the day.'],
                ['How often should I moisturise my baby?', 'At least twice a day for dry skin — once straight after the bath and once more during the day. Very dry or eczema-prone skin may need it 3–4 times a day.'],
                ['Can I use adult lotion on my baby?', 'It is better not to. Adult lotions often contain fragrance and other ingredients that can irritate a baby\'s thin skin. Use a product made for babies.'],
                ['Are these baby creams original?', 'Yes. Mitavin sells only original imported baby care products, with cash on delivery and 7-day returns.'],
            ],
        ],
        [
            'title' => 'Magnesium Glycinate in Bangladesh',
            'slug' => 'magnesium-glycinate-in-bangladesh',
            'focus_keyword' => 'magnesium glycinate price in Bangladesh',
            'meta_description' => 'Original magnesium glycinate supplements in Bangladesh — NatureBell, Nature\'s Bounty, Micro Ingredients & NOW. Compare price & strength, cash on delivery.',
            'rule_search' => 'magnesium glycinate, magnesium bisglycinate',
            'intro' => <<<'HTML'
<p>Compare original <strong>magnesium glycinate</strong> supplements and their price in Bangladesh — NatureBell, Nature's Bounty, Micro Ingredients and NOW Foods, in capsules and powder, from 240 mg to 1,500 mg per serving. All imported from the USA, with cash on delivery anywhere in Bangladesh.</p>
HTML,
            'content' => <<<'HTML'
<h2>What is magnesium glycinate?</h2>
<p>Magnesium is a mineral your body uses for muscle and nerve function, energy, sleep and bone health. Magnesium glycinate (also called bisglycinate) is magnesium bound to the amino acid glycine. It is one of the most easily absorbed forms and is gentle on the stomach, so it is less likely to cause the loose stools that cheaper forms such as magnesium oxide can.</p>

<h2>Why people take magnesium glycinate</h2>
<ul>
<li>To support relaxation and a better night's sleep</li>
<li>For muscle cramps and tension, especially after exercise</li>
<li>To fill a gap when the diet is low in green vegetables, nuts, seeds and whole grains</li>
</ul>
<p>Supplements support your diet; they are not a treatment for any disease.</p>

<h2>How to choose the right one</h2>
<ul>
<li><strong>Check the elemental magnesium:</strong> the label shows the magnesium glycinate amount and, separately, how much actual (elemental) magnesium it gives. Compare that second number between brands.</li>
<li><strong>Capsules or powder:</strong> capsules are easy and tasteless; powder lets you adjust the dose.</li>
<li><strong>Bottle size:</strong> large 240-capsule bottles cost less per day if you take it long-term.</li>
<li><strong>Brand:</strong> NatureBell, Nature's Bounty, Micro Ingredients and NOW Foods are well-known US brands with third-party tested products.</li>
</ul>

<h2>Magnesium glycinate price in Bangladesh</h2>
<p>Original imported magnesium glycinate in Bangladesh usually costs between ৳1,500 and ৳5,000 per bottle, depending on strength and capsule count. Work out the price per day to compare fairly.</p>

<h2>How and when to take it</h2>
<p>Most people take it in the evening, with or after food, because of its calming effect. Follow the dose on the label. If you have kidney disease, are pregnant or breastfeeding, or take regular medicines (for example antibiotics or blood-pressure tablets), ask your doctor first.</p>
HTML,
            'faqs' => [
                ['What is magnesium glycinate good for?', 'It is a well-absorbed, stomach-friendly form of magnesium that people take to support relaxation, sleep and muscle function, and to top up a diet low in magnesium.'],
                ['When is the best time to take magnesium glycinate?', 'Most people take it in the evening with food. Follow the dose on the label, and ask your doctor if you take other medicines.'],
                ['Is magnesium glycinate better than magnesium oxide?', 'Magnesium glycinate is absorbed better and is gentler on the stomach. Magnesium oxide is cheaper but less absorbed and more likely to cause loose stools.'],
                ['Are these supplements original?', 'Yes. Mitavin sells only original supplements imported from the USA, with batch and expiry details, cash on delivery and 7-day returns.'],
            ],
        ],
    ],

    /* ─────────── Product pages Google left out as too thin (only applied if still < 120 words) ─────────── */
    'descriptions' => [
        'avamys-nasal-spray-120-spray' => [
            'html' => <<<'HTML'
<p><strong>Avamys Nasal Spray (120 sprays)</strong> contains fluticasone furoate, a corticosteroid that reduces swelling and inflammation inside the nose. It is used to relieve the nasal symptoms of allergic rhinitis — a blocked or runny nose, sneezing and itching — and can also help with itchy, watery eyes caused by allergies.</p>
<h2>Key features</h2>
<ul>
<li>Once-daily nasal spray for seasonal and year-round allergies (dust, pollen, pets)</li>
<li>Fine, gentle mist with a side-actuated device that is easy to use</li>
<li>120 metered sprays per bottle</li>
</ul>
<h2>How to use</h2>
<p>Use Avamys exactly as your doctor prescribes. Shake the bottle well, blow your nose gently, insert the nozzle into one nostril pointing slightly outward (away from the middle of the nose), breathe in gently and press once. Repeat in the other nostril. Avamys works best when used regularly every day — it can take several days of consistent use to reach its full effect, so don't stop after one or two days.</p>
<h2>Important information</h2>
<p>Avamys is a prescription medicine. Talk to your doctor before use if you are pregnant or breastfeeding, have had recent nose surgery or injury, or take other steroid medicines. Do not use it for children unless a doctor has advised it. Read the patient leaflet inside the pack.</p>
<h2>Buy Avamys Nasal Spray in Bangladesh</h2>
<p>Mitavin supplies original, sealed Avamys with clear batch and expiry details. Order online with cash on delivery — usually 1–3 days inside Dhaka and 2–5 days elsewhere in Bangladesh.</p>
HTML,
            'faqs' => [
                ['How long does Avamys take to work?', 'Some people notice relief on the first day, but it usually takes several days of regular daily use to reach its full effect. Keep using it as your doctor advised.'],
                ['Do I need a prescription for Avamys?', 'Avamys is a prescription medicine. Use it only on a doctor\'s advice and at the dose they recommend.'],
                $deliveryFaq,
            ],
        ],
        'isispharma-teen-derm-gel-150ml' => [
            'html' => <<<'HTML'
<p><strong>IsisPharma Teen Derm Gel (150ml)</strong> is a soap-free cleansing gel for oily, combination and acne-prone skin. Made by the French dermatology brand Isis Pharma, it removes excess oil, sweat and impurities without stripping the skin, helping to keep pores clear and reduce the look of blemishes and blackheads.</p>
<h2>Key benefits</h2>
<ul>
<li>Purifies and cleanses oily and acne-prone skin</li>
<li>Soap-free and gentle — does not leave the skin tight or dry</li>
<li>Helps limit shine through the day</li>
<li>Suitable for the face and body, for teenagers and adults</li>
<li>Works well alongside acne treatments a dermatologist may prescribe</li>
</ul>
<h2>Who is it for?</h2>
<p>Teen Derm Gel suits anyone with oily or combination skin that gets spots, blackheads or enlarged pores — especially in Bangladesh's hot, humid weather, when skin produces more oil. If your skin is very sensitive or irritated by acne treatments, the Teen Derm Sensitive version is a milder option.</p>
<h2>How to use</h2>
<p>Use morning and evening. Wet your face, work a small amount of gel into a lather with your fingertips, massage gently for 30 seconds avoiding the eyes, then rinse well with lukewarm water and pat dry. Follow with a light, non-comedogenic moisturiser and, in the morning, sunscreen.</p>
<h2>Original Isis Pharma in Bangladesh</h2>
<p>Mitavin sells original imported Isis Pharma products with cash on delivery across Bangladesh and 7-day returns.</p>
HTML,
            'faqs' => [
                ['Is Teen Derm Gel good for acne?', 'Yes. It is a gentle purifying cleanser for oily and acne-prone skin that helps keep pores clear. For moderate or severe acne, use it together with the treatment your dermatologist prescribes.'],
                ['Can I use Teen Derm Gel twice a day?', 'Yes — it is made for daily use, morning and evening.'],
                $originalFaq('Isis Pharma Teen Derm Gel'),
            ],
        ],
        'aveeno-daily-moisturizing-with-soothing-oat-rich-emollients-lotion-71ml' => [
            'html' => <<<'HTML'
<p><strong>Aveeno Daily Moisturizing Lotion (71ml)</strong> is the travel size of Aveeno's best-known body lotion. Made with prebiotic oat and rich emollients, it moisturises dry skin for 24 hours and helps improve the skin's natural moisture barrier, leaving it soft and smooth without feeling greasy.</p>
<h2>Key benefits</h2>
<ul>
<li>Soothing oat formula that moisturises dry and normal skin</li>
<li>Lightweight and fast-absorbing — non-greasy</li>
<li>Fragrance-free and non-comedogenic, suitable for sensitive skin</li>
<li>Small 71ml size fits in a handbag, gym bag or travel kit</li>
</ul>
<h2>Who is it for?</h2>
<p>It is a good everyday moisturiser for anyone with dry or normal skin, including sensitive skin, and a convenient way to try Aveeno before buying a large bottle. Keep one in your bag for dry hands, elbows and legs during winter or in air-conditioned offices.</p>
<h2>How to use</h2>
<p>Apply generously to the body as often as needed, ideally straight after a bath or shower while the skin is still slightly damp, to lock in moisture.</p>
<h2>Original Aveeno in Bangladesh</h2>
<p>Mitavin sells original, imported Aveeno with clear batch and expiry details. Order online with cash on delivery anywhere in Bangladesh.</p>
HTML,
            'faqs' => [
                ['Is Aveeno Daily Moisturizing Lotion good for sensitive skin?', 'Yes. It is fragrance-free, non-comedogenic and made with soothing oat, so it suits most sensitive skin.'],
                ['Can I use it on my face?', 'It is made for the body, but many people use it on the face too because it is fragrance-free and non-comedogenic. Patch test first if your facial skin is acne-prone.'],
                $originalFaq('Aveeno lotion'),
            ],
        ],
        'cerave-eczema-relief-creamy-oil-236ml-usa' => [
            'html' => <<<'HTML'
<p><strong>CeraVe Eczema Relief Creamy Oil (236ml, USA)</strong> is a rich, oil-to-cream moisturiser for very dry, itchy and eczema-prone skin. It combines colloidal oatmeal, which soothes itching and irritation, with three essential ceramides that help restore the protective skin barrier. The texture spreads like an oil but absorbs like a cream.</p>
<h2>Key benefits</h2>
<ul>
<li>Helps relieve dryness, itching and irritation caused by eczema</li>
<li>Three essential ceramides (1, 3, 6-II) to repair the skin barrier</li>
<li>Colloidal oatmeal skin protectant</li>
<li>MVE technology releases moisture slowly through the day</li>
<li>Fragrance-free, suitable for adults, children and babies</li>
</ul>
<h2>Who is it for?</h2>
<p>It is made for very dry, rough or eczema-prone skin that a normal lotion doesn't fix — for example during winter, in air-conditioned rooms, or for skin that flares up after frequent washing.</p>
<h2>How to use</h2>
<p>Apply liberally to affected areas as often as needed, especially straight after bathing while the skin is still damp. For eczema flare-ups, follow your doctor's advice and use it alongside any treatment they prescribe.</p>
<h2>Original CeraVe from the USA</h2>
<p>This is the original US version of CeraVe, imported and sold by Mitavin with cash on delivery across Bangladesh and 7-day returns.</p>
HTML,
            'faqs' => [
                ['Can CeraVe Eczema Relief Creamy Oil be used on babies?', 'Yes. It is fragrance-free and suitable for babies, children and adults. For a baby with eczema, check with your paediatrician first.'],
                ['Is it greasy?', 'It feels like an oil when you apply it but absorbs like a cream, leaving the skin moisturised rather than oily.'],
                $originalFaq('CeraVe Eczema Relief Creamy Oil'),
            ],
        ],
        'aveeno-cracked-skin-relief-cica-balm-312g' => [
            'html' => <<<'HTML'
<p><strong>Aveeno Cracked Skin Relief CICA Balm (312g)</strong> is an intensive repair balm for very dry, rough and cracked skin. It combines prebiotic oat with CICA (Centella asiatica), a plant extract known for calming the skin, to soothe, protect and help restore cracked areas such as heels, hands, elbows and knees.</p>
<h2>Key benefits</h2>
<ul>
<li>Rich balm that relieves very dry and cracked skin</li>
<li>Oat and CICA to soothe and help strengthen the skin barrier</li>
<li>Fragrance-free, gentle enough for sensitive skin</li>
<li>Large 312g tub — ideal for regular, all-over use and for the whole family</li>
</ul>
<h2>Who is it for?</h2>
<p>Anyone with cracked heels, rough elbows, chapped hands from washing, or patches of very dry skin that ordinary lotions don't fix — especially in winter.</p>
<h2>How to use</h2>
<p>Apply a generous layer to dry, cracked areas as often as needed. For cracked heels, apply before bed and wear cotton socks overnight for the best results. Do not apply to open, bleeding wounds — see a doctor if cracks are deep or painful.</p>
<h2>Original Aveeno in Bangladesh</h2>
<p>Mitavin sells original, imported Aveeno with cash on delivery anywhere in Bangladesh and 7-day returns.</p>
HTML,
            'faqs' => [
                ['Is Aveeno CICA Balm good for cracked heels?', 'Yes. Apply a thick layer before bed and wear cotton socks overnight. Most people see softer heels within a few days of regular use.'],
                ['What is CICA?', 'CICA is Centella asiatica, a plant extract used in skincare to calm and soothe irritated or damaged skin.'],
                $originalFaq('Aveeno CICA Balm'),
            ],
        ],
        'natures-bounty-fish-oil-1000mg-300mg-of-omega-3-145-softgels' => [
            'html' => <<<'HTML'
<p><strong>Nature's Bounty Fish Oil 1000mg (145 softgels)</strong> gives 300mg of omega-3 fatty acids (EPA and DHA) in every softgel. Omega-3s are essential fats your body cannot make on its own; they support heart health and also play a role in brain and eye health. This large bottle is an easy way to add omega-3 to your daily routine if you don't eat oily fish regularly.</p>
<h2>Key features</h2>
<ul>
<li>1000mg fish oil with 300mg omega-3 (EPA + DHA) per softgel</li>
<li>Purified to remove mercury and other contaminants</li>
<li>Coated softgels to help reduce fishy aftertaste</li>
<li>145 softgels — a long-lasting supply</li>
<li>Made in the USA by Nature's Bounty</li>
</ul>
<h2>How to take</h2>
<p>Take one softgel one to three times a day with meals, or as directed on the label or by your doctor. Taking it with food improves absorption and reduces aftertaste.</p>
<h2>Important information</h2>
<p>This is a dietary supplement, not a medicine. If you are pregnant or breastfeeding, take blood-thinning medicine, or have a medical condition or a fish allergy, ask your doctor before use. Keep out of reach of children.</p>
<h2>Original Nature's Bounty in Bangladesh</h2>
<p>Mitavin sells original, imported Nature's Bounty supplements with batch and expiry details, cash on delivery and 7-day returns.</p>
HTML,
            'faqs' => [
                ['How much omega-3 is in each softgel?', 'Each 1000mg softgel gives 300mg of omega-3 fatty acids (EPA and DHA).'],
                ['When should I take fish oil?', 'Take it with a meal, which improves absorption and reduces fishy aftertaste. Follow the dose on the label.'],
                $originalFaq("Nature's Bounty Fish Oil"),
            ],
        ],
        'aveeno-absolutely-ageless-3-in-1-eye-cream-14g' => [
            'html' => <<<'HTML'
<p><strong>Aveeno Absolutely Ageless 3-in-1 Eye Cream (14g)</strong> targets three common under-eye concerns in one formula: the look of fine lines and wrinkles, dark circles and puffiness. It is made with an antioxidant-rich blackberry complex and has a light texture that absorbs quickly around the delicate eye area.</p>
<h2>Key benefits</h2>
<ul>
<li>Helps reduce the look of fine lines and crow's feet</li>
<li>Helps brighten the look of dark circles</li>
<li>Helps reduce the look of puffiness</li>
<li>Antioxidant blackberry complex</li>
<li>Gentle enough for daily use; ophthalmologist tested</li>
</ul>
<h2>Who is it for?</h2>
<p>It suits anyone who wants one simple product for tired-looking eyes — especially from the late 20s onwards, when fine lines and dryness around the eyes start to show.</p>
<h2>How to use</h2>
<p>Use morning and night after cleansing. Gently pat a small amount around the eye area with your ring finger, without rubbing. In the morning, follow with sunscreen to protect the delicate skin around your eyes.</p>
<h2>Original Aveeno in Bangladesh</h2>
<p>Mitavin sells original, imported Aveeno with cash on delivery anywhere in Bangladesh and 7-day returns. See more options in our <a href="/collections/best-eye-cream-in-bangladesh">best eye creams in Bangladesh</a> guide.</p>
HTML,
            'faqs' => [
                ['Does Aveeno Absolutely Ageless Eye Cream help with dark circles?', 'Yes. It is made to help brighten the look of dark circles, as well as reduce puffiness and fine lines, with regular morning and night use.'],
                ['How long does a 14g tube last?', 'Used twice a day with a small amount for both eyes, a 14g tube usually lasts around two months.'],
                $originalFaq('Aveeno eye cream'),
            ],
        ],
        'aptamil-3-growing-up-milk-with-pronutra-advance-1-2-years' => [
            'html' => <<<'HTML'
<p><strong>Aptamil 3 Growing Up Milk with Pronutra ADVANCE</strong> is a formula milk for toddlers from 1 to 2 years. At this age children move onto family foods but still need extra nutrients for growth. Aptamil 3 is designed to complement a varied toddler diet with nutrients such as iron, vitamin D and calcium.</p>
<h2>Key features</h2>
<ul>
<li>For toddlers aged 1–2 years, as part of a healthy, varied diet</li>
<li>Pronutra ADVANCE blend from Aptamil</li>
<li>Contains iron to support normal cognitive development</li>
<li>Vitamin D and calcium for normal bone growth</li>
<li>Imported original Aptamil</li>
</ul>
<h2>How to prepare</h2>
<p>Always follow the preparation table and instructions printed on the pack. Use freshly boiled water cooled as directed, the scoop provided, and a clean cup or bottle. Prepare each feed fresh and discard any leftover milk.</p>
<h2>Important information</h2>
<p>Breastfeeding is best for babies. Aptamil 3 is not suitable for babies under 12 months. Ask your doctor or health worker if you have questions about your child's diet.</p>
<h2>Original Aptamil in Bangladesh</h2>
<p>Mitavin sells original imported Aptamil with batch and expiry details. Order online with cash on delivery — usually 1–3 days in Dhaka and 2–5 days outside Dhaka.</p>
HTML,
            'faqs' => [
                ['What age is Aptamil 3 for?', 'Aptamil 3 is for toddlers from 1 to 2 years old, as part of a varied diet. It is not suitable for babies under 12 months.'],
                ['How many cups a day should my toddler drink?', 'Follow the guidance on the pack and your doctor\'s advice. Growing-up milk should complement, not replace, a varied diet of family foods.'],
                $originalFaq('Aptamil 3'),
            ],
        ],
        'aveeno-intense-moisture-skin-relief-hand-cream-100g' => [
            'html' => <<<'HTML'
<p><strong>Aveeno Skin Relief Intense Moisture Hand Cream (100g)</strong> is a rich hand cream for very dry, rough and chapped hands. Made with soothing oat, it gives intensive moisture that lasts, while absorbing quickly without leaving hands greasy — so you can use it throughout the day.</p>
<h2>Key benefits</h2>
<ul>
<li>Intensive moisture for very dry and chapped hands</li>
<li>Soothing oat formula, fragrance-free</li>
<li>Non-greasy — absorbs quickly so you can use your phone or keyboard straight away</li>
<li>Handy 100g tube for your bag, desk or bedside</li>
</ul>
<h2>Who is it for?</h2>
<p>Hands get dry faster than any other part of the body because of frequent washing, sanitiser, cooking and cleaning. This cream suits anyone with dry hands — especially in winter, for healthcare workers, cooks and anyone who washes their hands often.</p>
<h2>How to use</h2>
<p>Apply to clean hands as often as needed, and especially after washing. For very dry hands, apply a thick layer before bed and wear cotton gloves overnight.</p>
<h2>Original Aveeno in Bangladesh</h2>
<p>Mitavin sells original, imported Aveeno with cash on delivery anywhere in Bangladesh and 7-day returns.</p>
HTML,
            'faqs' => [
                ['Is Aveeno hand cream greasy?', 'No. It gives rich moisture but absorbs quickly, so hands don\'t feel greasy afterwards.'],
                ['How often can I apply it?', 'As often as you need — ideally after every hand wash, and a thicker layer at night for very dry hands.'],
                $originalFaq('Aveeno hand cream'),
            ],
        ],
        'natures-bounty-fish-oil-omega-3-1200mg360mg-200-softgel' => [
            'html' => <<<'HTML'
<p><strong>Nature's Bounty Fish Oil 1200mg (200 softgels)</strong> gives 360mg of omega-3 fatty acids (EPA and DHA) per softgel — a higher strength than standard 1000mg fish oil. Omega-3s are essential fats that support heart health and also play a role in brain and eye health. The 200-softgel bottle is a long-lasting, good-value supply.</p>
<h2>Key features</h2>
<ul>
<li>1200mg fish oil with 360mg omega-3 (EPA + DHA) per softgel</li>
<li>Purified to remove mercury and other contaminants</li>
<li>Rapid-release softgels, coated to help reduce fishy aftertaste</li>
<li>200 softgels per bottle</li>
<li>Made in the USA by Nature's Bounty</li>
</ul>
<h2>How to take</h2>
<p>Take one softgel one to three times a day with meals, or as directed on the label or by your doctor.</p>
<h2>1000mg or 1200mg — which one?</h2>
<p>The 1200mg softgel gives 20% more omega-3 per softgel than the 1000mg version, so you may need fewer softgels a day to reach the same intake. Compare the omega-3 amount, not just the fish-oil number, when choosing.</p>
<h2>Important information</h2>
<p>This is a dietary supplement, not a medicine. If you are pregnant or breastfeeding, take blood-thinning medicine, or have a medical condition or a fish allergy, ask your doctor before use.</p>
<h2>Original Nature's Bounty in Bangladesh</h2>
<p>Mitavin sells original, imported Nature's Bounty supplements with cash on delivery and 7-day returns.</p>
HTML,
            'faqs' => [
                ['How much omega-3 is in each softgel?', 'Each 1200mg softgel gives 360mg of omega-3 fatty acids (EPA and DHA).'],
                ['Is 1200mg better than 1000mg fish oil?', 'It gives more omega-3 per softgel (360mg vs 300mg), so you may need fewer softgels a day. Choose based on the omega-3 amount your doctor recommends.'],
                $originalFaq("Nature's Bounty Fish Oil"),
            ],
        ],
    ],

    /* ─────────── FAQs for product pages at Google position 5–20 (only if the product has none) ─────────── */
    'faqs' => [
        'noreva-aquareva-lip-balm-4gm' => [
            ['What is Noreva Aquareva Lip Balm used for?', 'It moisturises, softens and protects dry and chapped lips. It is a good choice for lips that dry out in winter or in air-conditioned rooms.'],
            ['How often should I apply it?', 'Whenever your lips feel dry — usually several times a day — and a thicker layer before bed.'],
            $originalFaq('Noreva Aquareva Lip Balm'),
            ['What is the Noreva lip balm price in Bangladesh?', 'The current price is shown at the top of this page. Mitavin delivers across Bangladesh with cash on delivery.'],
        ],
        'ethisun-sunscreen-200gm' => [
            ['Is Ethisun sunscreen good for oily skin?', 'Ethisun gives broad-spectrum SPF 50+ protection without a white cast. People with oily skin often prefer it because it spreads easily; apply a thin, even layer.'],
            ['How often should I reapply sunscreen?', 'Reapply every 2–3 hours when you are outdoors, and after sweating or washing your face.'],
            $originalFaq('Ethisun sunscreen'),
            $deliveryFaq,
        ],
        'isis-pharma-teen-derm-sensitive-gel-250ml' => [
            ['Who should use Teen Derm Sensitive Gel?', 'It is a gentle cleansing gel for oily, acne-prone skin that is also sensitive or irritated — for example by acne treatments.'],
            ['Can I use it every day?', 'Yes, it is made for daily use, morning and evening.'],
            $originalFaq('Isis Pharma Teen Derm Sensitive Gel'),
        ],
        'spermotrend-30-capsules' => [
            ['What is Spermotrend used for?', 'Spermotrend is a nutritional supplement made to support male reproductive health. It does not replace medical treatment — talk to a fertility doctor about your situation.'],
            ['How should I take Spermotrend?', 'Follow the dose on the pack or your doctor\'s advice. Supplements like this are usually taken daily for at least three months, because sperm take about 70–90 days to develop.'],
            $originalFaq('Spermotrend'),
            $deliveryFaq,
        ],
        'naturebell-magnesium-glycinate-capsules-500mg-240-tablets' => [
            ['What is magnesium glycinate good for?', 'It is a well-absorbed, stomach-friendly form of magnesium that people take to support relaxation, sleep and muscle function.'],
            ['When should I take it?', 'Most people take it in the evening with food. Follow the dose on the label and ask your doctor if you take other medicines.'],
            $originalFaq('NatureBell Magnesium Glycinate'),
            ['Where can I compare other magnesium glycinate brands?', 'See our magnesium glycinate in Bangladesh guide at mitavin.com/collections/magnesium-glycinate-in-bangladesh.'],
        ],
        'rowatinex-50-capsules' => [
            ['What is Rowatinex used for?', 'Rowatinex is a medicine used for kidney and urinary tract stones and related urinary problems. Use it only as advised by your doctor.'],
            $doctorFaq('Rowatinex'),
            $originalFaq('Rowatinex'),
            $deliveryFaq,
        ],
        'adaclin-gel-20g' => [
            ['What is Adaclin Gel used for?', 'Adaclin Gel is a topical acne medicine for mild to moderate acne. Use it as your doctor or dermatologist prescribes.'],
            ['How do I apply Adaclin Gel?', 'Usually a thin layer once a day, in the evening, on clean, dry skin over the whole affected area — not just on single spots. Avoid the eyes, lips and nostrils, and use sunscreen during the day.'],
            $doctorFaq('Adaclin Gel'),
        ],
        'clean-clear-morning-energy-shine-control-daily-facial-scrub' => [
            ['Is this scrub good for oily skin?', 'Yes. Clean & Clear Morning Energy Shine Control scrub is made for oily skin — it cleanses away excess oil and gently exfoliates to help control shine.'],
            ['Can I use a facial scrub every day?', 'This scrub is made for daily morning use. If your skin feels tight or irritated, use it every other day instead.'],
            $originalFaq('Clean & Clear scrub'),
        ],
        'ub-glow-face-wash-70ml' => [
            ['Which skin type is UB Glow Face Wash for?', 'It is made for daily cleansing of normal to oily skin and to help skin look fresher and brighter.'],
            ['How do I use it?', 'Wet your face with lukewarm water, massage a small amount for 30 seconds, rinse well and pat dry. Use morning and evening.'],
            $originalFaq('UB Glow Face Wash'),
        ],
        'symbicort-turbuhaler-4-5-160mcg-inhaler-60-doses' => [
            ['What is Symbicort Turbuhaler used for?', 'Symbicort contains budesonide and formoterol and is used for asthma and COPD. Use it only as your doctor prescribes.'],
            $doctorFaq('Symbicort Turbuhaler'),
            ['How many doses does it contain?', 'This Symbicort Turbuhaler 4.5/160 mcg contains 60 doses. The dose counter on the inhaler shows how many are left.'],
            $deliveryFaq,
        ],
    ],

    /* duplicate category merged into the one that stays: [duplicate slug, parent slug it must be under, keep slug] */
    'merges' => [
        ['food-supplements', 'foods-item', 'food-supplements-2'],
    ],
];
