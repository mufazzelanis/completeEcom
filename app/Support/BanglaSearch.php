<?php

namespace App\Support;

/**
 * Bangla search words → the English words product names are written in.
 *
 * Shoppers often type in Bangla ("সানস্ক্রিন", "বেবি লোশন", "সেরাভি"), but every product name,
 * brand and category is in English, so those searches used to find nothing. Product::scopeSearch
 * adds these English words as alternatives for each Bangla word, so "বেবি লোশন" finds the same
 * products as "baby lotion".
 *
 * Spellings vary a lot (ী/ি, ূ/ু, য়, chandrabindu), so words are normalised before the lookup.
 */
class BanglaSearch
{
    /** normalised Bangla word => English word(s) */
    private const WORDS = [
        // product types
        'সানস্ক্রিন' => ['sunscreen', 'sun cream', 'spf'], 'সানব্লক' => ['sunblock', 'sunscreen'], 'সান' => ['sun'],
        'ক্রিম' => ['cream'], 'লোশন' => ['lotion'], 'সিরাম' => ['serum'], 'জেল' => ['gel'], 'বাম' => ['balm'],
        'ময়েশ্চারাইজার' => ['moisturizer', 'moisturiser', 'moisturising'], 'মশ্চারাইজার' => ['moisturizer', 'moisturiser'],
        'ক্লিনজার' => ['cleanser'], 'ফেসওয়াশ' => ['face wash'], 'ওয়াশ' => ['wash'], 'টোনার' => ['toner'],
        'শ্যাম্পু' => ['shampoo'], 'শ্যাম্পো' => ['shampoo'], 'কন্ডিশনার' => ['conditioner'], 'সাবান' => ['soap'],
        'তেল' => ['oil'], 'অয়েল' => ['oil'], 'অইল' => ['oil'], 'পাউডার' => ['powder'], 'স্প্রে' => ['spray'],
        'মাস্ক' => ['mask'], 'স্ক্রাব' => ['scrub'], 'ওয়াইপস' => ['wipes'], 'ওয়াইপ' => ['wipes'],
        'ডায়াপার' => ['diaper', 'nappy', 'nappies', 'pants'], 'ন্যাপি' => ['nappy', 'nappies'], 'প্যান্ট' => ['pants'],
        'ট্যাবলেট' => ['tablet', 'tablets'], 'ক্যাপসুল' => ['capsule', 'capsules'], 'সিরাপ' => ['syrup'], 'গামি' => ['gummies', 'gummy'],
        'ড্রপ' => ['drops'], 'ড্রপস' => ['drops'], 'ফর্মুলা' => ['formula'], 'দুধ' => ['milk', 'formula'], 'মিল্ক' => ['milk'],
        'খাবার' => ['food'], 'ফুড' => ['food'], 'সিরিয়াল' => ['cereal'], 'চকলেট' => ['chocolate'], 'কফি' => ['coffee'],
        // supplements
        'ভিটামিন' => ['vitamin'], 'মাল্টিভিটামিন' => ['multivitamin', 'multi vitamin'], 'ক্যালসিয়াম' => ['calcium'],
        'আয়রন' => ['iron'], 'জিংক' => ['zinc'], 'জিঙ্ক' => ['zinc'], 'ম্যাগনেসিয়াম' => ['magnesium'],
        'ওমেগা' => ['omega'], 'ফিশ' => ['fish'], 'ফিস' => ['fish'], 'বায়োটিন' => ['biotin'], 'কোলাজেন' => ['collagen'],
        'প্রোটিন' => ['protein'], 'প্রোবায়োটিক' => ['probiotic'], 'ফলিক' => ['folic'], 'গ্লুকোসামিন' => ['glucosamine'],
        // body / concern
        'বেবি' => ['baby', 'kids', 'infant'], 'শিশু' => ['baby', 'kids', 'infant'], 'বাচ্চা' => ['baby', 'kids'], 'বাচ্চাদের' => ['baby', 'kids'],
        'ফেস' => ['face', 'facial'], 'মুখ' => ['face', 'facial'], 'মুখের' => ['face', 'facial'], 'স্কিন' => ['skin'], 'ত্বক' => ['skin'], 'ত্বকের' => ['skin'],
        'হেয়ার' => ['hair'], 'চুল' => ['hair'], 'চুলের' => ['hair'], 'আই' => ['eye'], 'চোখ' => ['eye'], 'চোখের' => ['eye'],
        'লিপ' => ['lip'], 'ঠোঁট' => ['lip'], 'ঠোঁটের' => ['lip'], 'হ্যান্ড' => ['hand'], 'হাত' => ['hand'], 'বডি' => ['body'], 'ফুট' => ['foot'],
        'ব্রণ' => ['acne', 'blemish'], 'একনে' => ['acne'], 'ড্রাই' => ['dry'], 'শুষ্ক' => ['dry'], 'অয়েলি' => ['oily'], 'তৈলাক্ত' => ['oily'],
        'সেনসিটিভ' => ['sensitive'], 'এক্সিমা' => ['eczema'], 'একজিমা' => ['eczema'], 'দাগ' => ['scar', 'spot', 'dark spot'],
        'ফর্সা' => ['brightening', 'whitening'], 'ব্রাইটেনিং' => ['brightening'], 'অ্যান্টি' => ['anti'], 'এন্টি' => ['anti'],
        'ডার্ক' => ['dark'], 'সার্কেল' => ['circle', 'circles'], 'নাইট' => ['night'], 'ডে' => ['day'],
        // brands
        'সেরাভি' => ['cerave'], 'সেরাভে' => ['cerave'], 'অ্যাভিনো' => ['aveeno'], 'এভিনো' => ['aveeno'], 'আভিনো' => ['aveeno'],
        'নিভিয়া' => ['nivea'], 'ডাভ' => ['dove'], 'হিমালয়া' => ['himalaya'], 'জনসন' => ['johnson'], 'জনসনস' => ['johnson'],
        'বুটস' => ['boots'], 'ভ্যাসলিন' => ['vaseline'], 'নিউট্রোজেনা' => ['neutrogena'], 'সিটাফিল' => ['cetaphil'],
        'রোশ' => ['roche'], 'পোসে' => ['posay'], 'ওর্ডিনারি' => ['ordinary'], 'অর্ডিনারি' => ['ordinary'],
        'নেচারস' => ['natures', 'nature'], 'বাউন্টি' => ['bounty'], 'এনফামিল' => ['enfamil'], 'অ্যাপটামিল' => ['aptamil'],
        'সিমিলাক' => ['similac'], 'সেরেলাক' => ['cerelac'], 'প্যাম্পার্স' => ['pampers'], 'হাগিস' => ['huggies'],
        'ভাইটাবায়োটিক্স' => ['vitabiotics'], 'লরিয়াল' => ['loreal'], 'গার্নিয়ার' => ['garnier'], 'পন্ডস' => ['ponds'],
    ];

    private static ?array $map = null;

    /** English alternatives for one search word (empty for words that aren't Bangla / not known). */
    public static function english(string $word): array
    {
        if (! preg_match('/\p{Bengali}/u', $word)) {
            return [];
        }
        self::$map ??= collect(self::WORDS)->mapWithKeys(fn ($en, $bn) => [self::normalize($bn) => $en])->all();

        $w = self::normalize($word);
        if (isset(self::$map[$w])) {
            return self::$map[$w];
        }
        // Bangla case endings: "ক্রিমের", "বেবিদের", "চুলে" → the word itself
        foreach (['গুলোর', 'গুলো', 'দের', 'এর', 'ের', 'র', 'ে'] as $suffix) {
            if (mb_strlen($w) > mb_strlen($suffix) + 1 && str_ends_with($w, $suffix)) {
                $stem = mb_substr($w, 0, -mb_strlen($suffix));
                if (isset(self::$map[$stem])) {
                    return self::$map[$stem];
                }
            }
        }

        return [];
    }

    /** One spelling for the common variants: long/short vowel signs, nukta forms, chandrabindu. */
    public static function normalize(string $w): string
    {
        $w = \Normalizer::isNormalized($w, \Normalizer::FORM_C) ? $w : (\Normalizer::normalize($w, \Normalizer::FORM_C) ?: $w);

        return strtr($w, [
            "\u{09AF}\u{09BC}" => "\u{09DF}", // য + ় → য়
            "\u{09A1}\u{09BC}" => "\u{09DC}", // ড + ় → ড়
            "\u{09A2}\u{09BC}" => "\u{09DD}", // ঢ + ় → ঢ়
            'ী' => 'ি', 'ূ' => 'ু', 'ঁ' => '', 'ৈ' => 'ৈ', "\u{200C}" => '', "\u{200D}" => '',
        ]);
    }
}
