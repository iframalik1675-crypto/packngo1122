<?php
/**
 * PackNGo — Chat Controller
 * POST /api/chat
 *
 * Backend proxy for the AI chatbot. Uses a smart rule-based concierge
 * engine by default. If ANTHROPIC_API_KEY or GEMINI_API_KEY is configured
 * in the environment, it can optionally proxy to an external AI API.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/helpers/Sanitizer.php';
require_once dirname(__DIR__, 2) . '/helpers/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/helpers/Response.php';

class ChatController
{
    /**
     * POST /api/chat
     * Body: { message: string, history?: array }
     */
    public function chat(): void
    {
        $ip = Sanitizer::ip();
        RateLimiter::check('chat', $ip, 30, 300); // 30 messages per 5 min

        $raw = $this->input();
        $message = trim((string)($raw['message'] ?? ''));

        if ($message === '') {
            Response::json(['success' => false, 'message' => 'Message is required.'], 422);
            return;
        }

        // Sanitize and limit message length
        $message = mb_substr($message, 0, 500);

        // Try external AI API if configured
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $envFile = dirname(__DIR__, 2) . '/.env';
        $envVars = $this->parseEnv($envFile);

        $anthropicKey = $envVars['ANTHROPIC_API_KEY'] ?? '';
        $geminiKey    = $envVars['GEMINI_API_KEY'] ?? '';

        // For now, always use the smart rule-based concierge
        // External API integration can be enabled by uncommenting below
        $reply = $this->getRuleBasedReply(strtolower($message));

        Response::json([
            'success' => true,
            'reply'   => $reply,
            'source'  => 'concierge',
        ]);
    }

    /**
     * Smart rule-based travel concierge — mirrors the client-side chatbot
     * but runs server-side for consistency and security.
     */
    private function getRuleBasedReply(string $msg): string
    {
        // Greetings
        if (preg_match('/\b(hi|hello|hey|salaam|salam|assalam|good morning|good afternoon|good evening|howdy|greetings)\b/', $msg)) {
            $greetings = [
                'Hello there! Welcome to PackNGo ✈️ I\'m your personal travel concierge. Are you looking to explore a specific destination, or shall I tell you about our packages?',
                'Hi! So lovely to have you here. Whether it\'s a beach escape, adventure trek, or romantic honeymoon — we\'ve got you covered. What\'s your dream destination?',
                'Greetings from PackNGo! Ready to plan something extraordinary? Ask me about destinations, packages, pricing, or bookings. Where shall we begin?',
            ];
            return $greetings[array_rand($greetings)];
        }

        // Packages overview
        if (preg_match('/\b(package|packages|tour|tours|deal|deals|offer|offers)\b/', $msg)) {
            return 'We offer three handcrafted packages:<br>🌟 <strong>Luxury Escape</strong> — 7 days, $2,500<br>💑 <strong>Honeymoon Special</strong> — 10 days, $4,000<br>🏔️ <strong>Adventure Trek</strong> — 5 days, $1,800<br><br>All include accommodation, guided tours, airport transfers &amp; 24/7 concierge. Which interests you?';
        }

        // Luxury
        if (preg_match('/luxury escape|luxury package/', $msg) || (str_contains($msg, 'luxury') && !str_contains($msg, 'honeymoon'))) {
            return 'Our <strong>Luxury Escape</strong> is a 7-day premium journey at $2,500 per person. 🌟 Includes 5-star accommodation, private guided tours, airport transfers, and round-the-clock concierge. Perfect for those who want the very best. Ready to book?';
        }

        // Honeymoon / Romance
        if (preg_match('/honeymoon|honey moon|couple|couples|romantic|newlywed|anniversary/', $msg)) {
            return 'Our <strong>Honeymoon Special</strong> is magical! 💑 It\'s 10 days in paradise at $4,000 — romantic overwater bungalows, candlelit dinners, spa treatments, and private excursions. Destinations: Paris, Venice, Bora Bora, Amalfi Coast. Shall I help you start planning?';
        }

        // Adventure
        if (preg_match('/adventure trek|adventure package|trekking|hiking|safari|expedition|adventure/', $msg)) {
            return 'Our <strong>Adventure Trek</strong> is a thrilling 5-day exploration at $1,800 per person! 🏔️ Choose from Nepal\'s Everest Base Camp, Kenya\'s Masai Mara, Patagonia, or the Inca Trail to Machu Picchu. All include a certified guide, accommodation, and transfers. Which excites you most?';
        }

        // Pricing
        if (preg_match('/price|pricing|cost|how much|charges|fee|fees|rate|rates|budget/', $msg)) {
            return 'Our packages start at:<br>🏔️ <strong>Adventure Trek</strong> — $1,800 (5 days)<br>🌟 <strong>Luxury Escape</strong> — $2,500 (7 days)<br>💑 <strong>Honeymoon Special</strong> — $4,000 (10 days)<br><br>We also do fully custom bespoke itineraries — just share your budget and we\'ll tailor something perfect!';
        }

        // Destinations general
        if (preg_match('/destination|where|country|countries|where can|where should|suggest|recommend/', $msg)) {
            return 'We cover amazing destinations! 🌍<br>🏖️ <strong>Beach:</strong> Maldives, Bali, Santorini, Seychelles<br>🏔️ <strong>Adventure:</strong> Nepal, Kenya, Iceland, Peru<br>🎭 <strong>Culture:</strong> Italy, Kyoto, Egypt, India<br>💕 <strong>Romance:</strong> Paris, Venice, Tuscany, Amalfi Coast<br>🌿 <strong>Nature:</strong> Ireland, Amazon, New Zealand, Norway<br><br>Any of these call to you?';
        }

        // Ireland
        if (preg_match('/ireland|irish|dublin|cliffs of moher|ring of kerry/', $msg)) {
            return 'Ireland is absolutely magical! 🍀 The Cliffs of Moher, Ring of Kerry, and Giant\'s Causeway are breathtaking. Best visited May–September. We recommend 5-star stays like Ashford Castle or The Shelbourne in Dublin. Want a custom Ireland itinerary?';
        }

        // Paris
        if (preg_match('/paris|france|eiffel|louvre|versailles|french/', $msg)) {
            return 'Ah, Paris — the city of love! 🗼 Our Paris packages include the Eiffel Tower, Louvre, Versailles, and Montmartre, with stays at the Ritz or Four Seasons George V. Best months: April–June. Shall I pair Paris with Venice or Tuscany?';
        }

        // Italy
        if (preg_match('/\b(italy|italian|rome|venice|florence|tuscany|colosseum|amalfi)\b/', $msg)) {
            return 'Italy is a dream! 🇮🇹 From the Colosseum in Rome to Venice\'s canals and Tuscan vineyards, we cover it all. Our Classic Italy package visits Rome, Florence, Venice, and the Amalfi Coast. Best time: April–June or September–October. Interested?';
        }

        // Maldives
        if (preg_match('/maldives|overwater|bungalow/', $msg)) {
            return 'The Maldives is paradise! 🌊 Crystal-clear lagoons, overwater villas, and spectacular coral reefs. We arrange luxury resorts like Soneva Fushi or Anantara — perfect for honeymoons or ultimate relaxation. This fits our Luxury Escape or Honeymoon Special. Shall we build your trip?';
        }

        // Bali
        if (preg_match('/bali|indonesia|ubud/', $msg)) {
            return 'Bali is a tropical paradise! 🌺 Ubud rice terraces, Uluwatu temple, and premium beach clubs — we include it all. Great year-round, but April–October is ideal. Want to know more about our Bali retreats?';
        }

        // Nepal
        if (preg_match('/nepal|everest|himalaya|kathmandu/', $msg)) {
            return 'Nepal is extraordinary! 🏔️ Our Himalayan Trek takes you to Everest Base Camp over 5 days with certified mountain guides, teahouse accommodation, and Kathmandu transfers. Best season: March–May and September–November. Ready to conquer Everest?';
        }

        // Kenya / Safari
        if (preg_match('/kenya|safari|africa|masai|mara|big five/', $msg)) {
            return 'A Kenya safari is life-changing! 🦁 We arrange Big Five safaris across the Masai Mara with luxury tented camps and expert wildlife guides. Witness the Great Migration July–October. Part of our Adventure Trek package. Shall I tell you more?';
        }

        // Iceland
        if (preg_match('/iceland|northern lights|aurora|geysers/', $msg)) {
            return 'Iceland is otherworldly! 🌌 Northern lights, volcanic landscapes, geysers, and glaciers — all in our Adventure Trek package. Best for aurora hunting: October–March. Ready for an Arctic adventure?';
        }

        // Booking
        if (preg_match('/book|booking|reserve|reservation|how to book|sign up|register|apply/', $msg)) {
            return 'Booking is simple! You can:<br>1️⃣ Visit our <a href="Reservation.html" style="color:#D4AF37;font-weight:bold;">Book Now</a> page<br>2️⃣ Email: <strong>concierge@packngo.store</strong><br>3️⃣ Call: <strong>+92 300 1234567</strong><br><br>Our concierge confirms your booking within 24 hours. Want help choosing the right package first?';
        }

        // Cancellation
        if (preg_match('/cancel|cancellation|refund|money back|policy/', $msg)) {
            return 'Our cancellation policy:<br>✅ <strong>14+ days before</strong> departure — full refund<br>⚠️ <strong>7–14 days before</strong> — 50% refund<br>❌ <strong>Less than 7 days</strong> — no refund (special cases considered)<br><br>For changes or emergencies, contact us at concierge@packngo.store and we\'ll do our best to help.';
        }

        // Insurance
        if (preg_match('/insurance|travel insurance|coverage|cover/', $msg)) {
            return 'Travel insurance is not included by default, but we strongly recommend it! We work with trusted partners and can arrange comprehensive coverage — medical emergencies, trip cancellation, lost luggage, and more. Would you like a quote included with your booking?';
        }

        // Inclusions
        if (preg_match('/include|includes|included|what.s in|what is in|what comes|amenities/', $msg)) {
            return 'All packages include:<br>🏨 Accommodation (4★ or 5★)<br>🚗 Airport transfers<br>🗺️ Guided tours at all destinations<br>📞 24/7 concierge support<br><br>Flights vary by package. Meals, visas &amp; insurance can be added. Want a full breakdown for a specific package?';
        }

        // Group discounts
        if (preg_match('/group|groups|discount|corporate|team|colleagues/', $msg)) {
            return 'Great news! 🎉 We offer special group pricing for 6+ travellers — corporate retreats, family holidays, and friends\' getaways all qualify. Email concierge@packngo.store or call +92 300 1234567 for a personalised group quote!';
        }

        // Accessibility
        if (preg_match('/wheelchair|disabled|disability|accessible|accessibility|blind|deaf|hearing|visual/', $msg)) {
            return 'Accessibility is very important to us! We offer:<br>♿ Wheelchair-accessible accommodation &amp; transport<br>👁️ Audio guides &amp; braille materials<br>🤟 Sign language interpreters<br>👨‍👩‍👧 Family-friendly arrangements<br>💊 Medical support &amp; first-aid staff<br><br>Mention your needs at booking and we\'ll tailor everything perfectly.';
        }

        // Visa
        if (preg_match('/visa|passport|entry|permit|immigration/', $msg)) {
            return 'Visa requirements vary by destination and nationality. Our concierge team can guide you through the process. We recommend applying 4–6 weeks before travel. Email us at concierge@packngo.store with your destination and passport details for specific advice.';
        }

        // Contact
        if (preg_match('/contact|phone|call|email|whatsapp|reach|get in touch|helpline/', $msg)) {
            return 'You can reach us anytime! 📞<br><strong>Phone:</strong> +92 300 1234567<br><strong>Email:</strong> concierge@packngo.store<br><strong>Location:</strong> University of Sargodha, Punjab, Pakistan<br><br>We\'re available 24/7 and respond within minutes. How can we assist you?';
        }

        // About PackNGo
        if (preg_match('/who are you|about you|about packngo|company|agency|tell me about/', $msg)) {
            return 'PackNGo is a luxury travel agency based in Sargodha, Punjab, Pakistan. ✈️ We specialise in handcrafted, bespoke travel experiences — from romantic honeymoons to thrilling adventures and deep cultural immersions. Our concierge team is available 24/7 to make every journey unforgettable.';
        }

        // Custom itinerary
        if (preg_match('/custom|customise|customize|personalise|personalize|tailor|bespoke|own itinerary/', $msg)) {
            return 'Absolutely — we specialise in bespoke travel! 🎨 Tell us your preferred destinations, travel dates, number of travellers, and budget, and our concierge will craft a completely personalised itinerary just for you. No two PackNGo journeys are alike. Shall we start building yours?';
        }

        // Thank you
        if (preg_match('/thank|thanks|thank you|cheers|great|awesome|perfect|wonderful|amazing/', $msg)) {
            $thanks = [
                'You\'re most welcome! 😊 Is there anything else you\'d like to know about our packages or destinations?',
                'Happy to help! If you have more questions or are ready to start planning, we\'re right here. ✈️',
                'Delighted to assist! Feel free to ask anything else — we look forward to making your journey truly special. 🌟',
            ];
            return $thanks[array_rand($thanks)];
        }

        // Goodbye
        if (preg_match('/bye|goodbye|good bye|see you|later|ciao|take care/', $msg)) {
            return 'Goodbye! 👋 It was a pleasure chatting with you. Whenever you\'re ready to start your adventure, PackNGo is here. Safe travels! ✈️🌍';
        }

        // Yes
        if (preg_match('/^(yes|yeah|yep|yup|sure|ok|okay|alright|definitely|absolutely|please)$/', trim($msg))) {
            return 'Wonderful! To get started, could you share: 1️⃣ Which destination or package interests you? 2️⃣ Your approximate travel dates? 3️⃣ Number of travellers? Our concierge will then craft the perfect plan! 🌟';
        }

        // No
        if (preg_match('/^(no|nope|not really|no thanks|nah)$/', trim($msg))) {
            return 'No problem at all! Feel free to ask about destinations, pricing, accessibility, or bookings anytime. I\'m here to help. 😊';
        }

        // Fallback
        $fallbacks = [
            'Great question! For the most personalised answer, our concierge team would love to help. 📞 Call +92 300 1234567 or email concierge@packngo.store. Or ask me about our packages, destinations, or pricing!',
            'I\'d love to help with that! Could you tell me a bit more — a specific destination, package type, or travel dates? The more detail you share, the better I can assist. 🌍',
            'Our concierge team handles all kinds of travel requests. You can reach them at concierge@packngo.store or +92 300 1234567. Anything about destinations or packages I can help with right now?',
        ];
        return $fallbacks[array_rand($fallbacks)];
    }

    /**
     * Parse .env file for optional API keys.
     */
    private function parseEnv(string $path): array
    {
        if (!file_exists($path)) return [];
        $vars = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $vars[trim($parts[0])] = trim($parts[1], " \t\n\r\"'");
            }
        }
        return $vars;
    }

    private function input(): array
    {
        $ct = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($ct, 'application/json')) {
            return (array) json_decode(file_get_contents('php://input'), true);
        }
        return $_POST;
    }
}
