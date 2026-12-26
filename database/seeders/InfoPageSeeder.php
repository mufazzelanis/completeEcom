<?php

namespace Database\Seeders;

use App\Models\Faq;
use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Starting text for the information pages every shop needs: About, Return Policy, Terms, Privacy, FAQ.
 *
 *   php artisan db:seed --class=InfoPageSeeder
 *
 * Only creates what is missing — a page or question the shop already has is never touched. The text
 * describes what this software really does (who can cancel, how returns are asked for, what is stored);
 * the owner should read it and change it to the shop's own rules in Admin → CMS → Pages.
 * {return_days}, {delivery_dhaka} and {delivery_outside} are filled in from Settings when shown.
 */
class InfoPageSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->pages() as $i => [$slugs, $title, $description, $content]) {
            if (! Page::whereIn('slug', $slugs)->exists()) {
                Page::create([
                    'type' => 'static', 'template' => 'default', 'is_active' => true, 'sort_order' => $i,
                    'slug' => $slugs[0], 'title' => $title, 'meta_description' => $description, 'content' => trim($content),
                ]);
            }
        }

        if (! Faq::exists()) {
            foreach ($this->faqs() as $i => [$category, $question, $answer]) {
                Faq::create(['category' => $category, 'question' => $question, 'answer' => $answer, 'is_active' => true, 'sort_order' => $i]);
            }
        }
    }

    private function pages(): array
    {
        return [
            [['about-us', 'about'], 'About Us', 'Who we are, how we deliver across Bangladesh and how to reach us.', <<<'HTML'
<p>We are an online shop in Bangladesh. You can order from any district, pay in the way that suits you, and follow your order until it reaches your door.</p>
<h2>How ordering works</h2>
<ul>
<li>Choose your products and place the order with your name, phone number and address.</li>
<li>We confirm the order and send it out.</li>
<li>Delivery usually takes {delivery_dhaka} days inside Dhaka and {delivery_outside} days outside Dhaka.</li>
</ul>
<h2>Need help?</h2>
<p>Write to us from the <a href="/contact">contact page</a>, or check an order on the <a href="/track-order">order tracking page</a>.</p>
HTML],
            [['return-policy'], 'Return Policy', 'How to return a product, how long you have and how refunds are paid.', <<<'HTML'
<p>If something is wrong with your order, tell us within {return_days} days of receiving it.</p>
<h2>When you can return a product</h2>
<ul>
<li>It arrived damaged or does not work.</li>
<li>It is not the product, size or colour you ordered.</li>
<li>It is unused and in its original packaging, with everything that came in the box.</li>
</ul>
<h2>How to ask for a return</h2>
<ol>
<li>Sign in and open the order under <a href="/orders">My Orders</a>.</li>
<li>Once the order is marked as delivered, choose the return option, pick the items and tell us the reason.</li>
<li>Choose a refund, an exchange or store credit. We review the request and reply to you.</li>
</ol>
<h2>Refunds</h2>
<p>When a refund is approved, we pay it back to you and contact you on the phone number of the order to arrange it.</p>
<h2>Cancelling an order</h2>
<p>You can cancel an order yourself while it is still pending. After that, please <a href="/contact">contact us</a>.</p>
HTML],
            [['terms-conditions', 'terms'], 'Terms & Conditions', 'The rules for ordering, prices, payment and delivery in our shop.', <<<'HTML'
<p>By placing an order in this shop you agree to these terms.</p>
<h2>Orders</h2>
<p>Please give your correct name, phone number and address. We may call to confirm an order, and we may cancel one that we cannot confirm or that looks fraudulent.</p>
<h2>Prices and stock</h2>
<p>Prices are in Bangladeshi taka (৳). The delivery charge is shown before you place the order. If a product runs out or a price was shown by mistake, we will contact you before going further.</p>
<h2>Payment</h2>
<p>The payment methods available to you are shown at checkout. For mobile banking, enter the transaction ID and the number you paid from, so that we can check the payment.</p>
<h2>Delivery</h2>
<p>Delivery usually takes {delivery_dhaka} days inside Dhaka and {delivery_outside} days outside Dhaka. Weather, holidays or strikes can make it longer.</p>
<h2>Returns</h2>
<p>See our <a href="/pages/return-policy">Return Policy</a>.</p>
HTML],
            [['privacy-policy', 'privacy'], 'Privacy Policy', 'What information we keep about you, why, and how to have it removed.', <<<'HTML'
<h2>What we keep</h2>
<ul>
<li><strong>Order details:</strong> your name, phone number, address, email if you give one, and what you ordered.</li>
<li><strong>Checkout details:</strong> if you type your phone number at checkout but do not finish, we may keep it to help you complete the order.</li>
<li><strong>Visits:</strong> the pages you open, your device and browser, your IP address and the site you came from.</li>
</ul>
<h2>Why we keep it</h2>
<p>To deliver your orders, answer your questions, prevent fake orders and improve the shop.</p>
<h2>Who sees it</h2>
<p>We share what is needed with the courier that delivers your order and with the payment service you use. If we use advertising or statistics tools such as Facebook or Google, they may receive information about your visit and your purchase.</p>
<h2>Cookies</h2>
<p>We use cookies to keep your cart and your sign-in working, and to understand how the shop is used.</p>
<h2>Your choices</h2>
<p>To see, correct or remove your information, write to us from the <a href="/contact">contact page</a>.</p>
HTML],
        ];
    }

    private function faqs(): array
    {
        return [
            ['Orders', 'How do I place an order?', 'Add the products to your cart, go to checkout, fill in your name, phone number and address, choose how to pay and place the order.'],
            ['Orders', 'How do I track my order?', 'Open the Track Order page and enter your order number with the phone number you used.'],
            ['Orders', 'Can I cancel my order?', 'Yes, from My Orders while the order is still pending. After that, please contact us.'],
            ['Delivery', 'How long does delivery take?', 'Usually {delivery_dhaka} days inside Dhaka and {delivery_outside} days outside Dhaka.'],
            ['Payment', 'How can I pay?', 'The payment methods you can use are shown at checkout.'],
            ['Returns', 'Can I return a product?', 'Yes, within {return_days} days of receiving it. See the Return Policy for how it works.'],
        ];
    }
}
