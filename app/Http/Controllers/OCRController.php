<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\DomCrawler\Crawler;
use thiagoalessio\TesseractOCR\TesseractOCR;

class OCRController extends Controller
{
    public function scanCard1(Request $request)
    {
        $request->validate([
            'card_image' => 'required|image|max:4096'
        ]);

        $path = $request->file('card_image')->store('cards', 'public');

        $fullPath = storage_path('app/public/' . $path);

        // return $fullPath;

        $text = (new TesseractOCR($fullPath))
            ->executable('C:\Program Files\Tesseract-OCR\tesseract.exe')
            ->lang('eng') // বাংলা হলে ->lang('ben')
            ->run();

        // এখন pattern ধরবো
        return response()->json([
            'raw_text' => $text
        ]);
    }

    public function scanCard2(Request $request)
    {
        $request->validate([
            'card_image' => 'required|image|max:4096'
        ]);

        $path = $request->file('card_image')->store('cards', 'public');
        $fullPath = storage_path('app/public/' . $path);

        // OCR Read
        $text = (new TesseractOCR($fullPath))
            ->executable('C:\Program Files\Tesseract-OCR\tesseract.exe')
            ->lang('eng')
            ->run();

        // ---------- CLEAN ----------
        $clean = preg_replace('/[^A-Za-z0-9\/\s]/', ' ', $text);
        $clean = preg_replace('/\s+/', ' ', trim($clean));

        // ---------- CARD NUMBER ----------
        $cardNumber = null;
        $maskedNumber = null;

        if (preg_match('/\d{4}\s?\d{4}\s?\d{4}\s?\d{4}/', $clean, $m)) {
            $cardNumber = str_replace(' ', '', $m[0]);
            $maskedNumber = 'XXXX XXXX XXXX ' . substr($cardNumber, -4);
        }

        // ---------- EXPIRY ----------
        $expiry = null;
        if (preg_match('/(\d{2})[\/\.](\d{2})/', $clean, $m)) {
            $expiry = $m[0];
        }

        // ---------- NAME ----------
        $name = null;
        if (preg_match('/[A-Z]+\s+[A-Z]+/', $clean, $m)) {
            $name = $m[0];
        }

        // ---------- CARD TYPE ----------
        $cardType = str_contains(strtolower($clean), 'visa')
            ? 'Visa'
            : (str_contains(strtolower($clean), 'master') ? 'Mastercard' : 'Unknown');

        return response()->json([
            'raw_text' => $text,
            'parsed' => [
                'card_type' => $cardType,
                'card_number' => $maskedNumber,   // only masked — SAFE
                'expiry' => $expiry,
                'name' => $name
            ]
        ]);
    }

    public function scanCard3(Request $request)
    {

        $request->validate([
            'card_image' => 'required|image|max:4096'
        ]);

        // store image
        $path = $request->file('card_image')->store('cards', 'public');
        $fullPath = storage_path('app/public/' . $path);

        // OCR
        $text = (new TesseractOCR($fullPath))
            ->executable('C:\Program Files\Tesseract-OCR\tesseract.exe')
            ->lang('eng')
            ->run();

        return  $lines = preg_split("/\r\n|\n|\r/", strtoupper($text));

        $possibleNumbers = [];

        foreach ($lines as $line) {
            // শুধু digit + space রেখে দাও
            $onlyDigits = preg_replace('/\D/', '', $line);

            if (strlen($onlyDigits) >= 13 && strlen($onlyDigits) <= 19) {
                $possibleNumbers[] = $onlyDigits;
            }
        }


        return response()->json([
            'raw_text' => $text,
            'possibleNumbers' => $possibleNumbers,
        ]);
    }


    public function scanCard(Request $request)
    {
        $request->validate([
            'card_image' => 'required|image|max:4096'
        ]);

        $path = $request->file('card_image')->store('cards', 'public');
        $fullPath = storage_path('app/public/' . $path);

        $text = (new TesseractOCR($fullPath))
            ->executable('C:\Program Files\Tesseract-OCR\tesseract.exe')
            ->lang('eng')
            ->run();

        $lines = preg_split("/\r\n|\n|\r/", strtoupper($text));

        // Initialize variables
        $id = "";
        $number = "";
        $titleParts = [];
        $barcode = "";

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            // 1. Extract ID (looking for # followed by numbers)
            if (preg_match('/#(\d+)/', $line, $matches)) {
                $id = "#" . $matches[1];
            }

            // 2. Extract Barcode/Cert (The long number at the end, usually 8-10 digits)
            // We look for digits at the end of a line or after an equals sign
            $onlyDigits = preg_replace('/\D/', '', $line);
            if (strlen($onlyDigits) >= 8) {
                $barcode = $onlyDigits;
            }

            // 3. Extract Grade/Number (Specific single or double digit at the end of a line)
            // In your example "1ST ED. 6", the 6 is the number/grade.
            if (preg_match('/\b(\d{1,2})$/', $line, $matches)) {
                $number = $matches[1];
            }

            // 4. Build Title
            // Clean up symbols and build a readable title
            $cleanLine = preg_replace('/[()=\|]/', '', $line); // Remove ( ) = |
            $cleanLine = preg_replace('/#\d+/', '', $cleanLine); // Remove the ID from title
            $cleanLine = preg_replace('/\b\d{8,}\b/', '', $cleanLine); // Remove long barcode from title

            if (!empty(trim($cleanLine))) {
                $titleParts[] = trim($cleanLine);
            }
        }

        // Format Title: Merge lines, remove extra spaces
        $fullTitle = implode(' ', $titleParts);
        $fullTitle = preg_replace('/\s+/', ' ', $fullTitle);


        return trim($fullTitle);

        $prompt = trim($fullTitle) . ' এই data থেকে এই card er titile টা আমাকে ebay.com থেকে আনে দাও, সুখু title টা দিবা';

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post(
            "https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash:generateContent?key=" . env('GEMINI_API_KEY'),
            [
                'contents' => [
                    ['parts' => [['text' => $prompt]]]
                ]
            ]
        );

        $result = $response->json();
        $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? null;

        return response()->json([
            'status' => true,
            'message' => 'Success',
            'data' => [
                'ai_response' => $text,

            ],
        ]);


        return response()->json([
            'id' => $id,
            'number' => $number,
            'title' => trim($fullTitle),
            'barcode' => $barcode,
        ]);
    }

    public function aiSearch1(Request $request)
    {
        $prompt = " id: #057, number: 6 ,title: W 2012 POKEMON JPN. B & W GARCHOMP EX-MT THUNDER KNUCKLE-1ST ED. 6 TE, barcode: 126188935 এই data থেকে এই card er titile টা আমাকে ebay.com থেকে আনে দাও, সুখু title টা দিবা";

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post(
            "https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash:generateContent?key=" . env('GEMINI_API_KEY'),
            [
                'contents' => [
                    ['parts' => [['text' => $prompt]]]
                ]
            ]
        );

        $result = $response->json();
        $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? null;

        return response()->json([
            'status' => true,
            'message' => 'Success',
            'data' => [
                'ai_response' => $text,

            ],
        ]);
    }

    public function aiSearch2(Request $request)
    {
        // ১. ভ্যালিডেশন (ইমেজ ফাইল চেক করা)
        $request->validate([
            'card_image' => 'required|image|max:4096'
        ]);

        $apiKey = env('GEMINI_API_KEY');

        // সঠিক এবং স্ট্যাবল মডেল পাথ
        $url = "https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

        // ২. ইমেজ ফাইলটিকে Base64 ফরম্যাটে রূপান্তর করা
        $imageFile = $request->file('card_image');
        $imageData = base64_encode(file_get_contents($imageFile));
        $mimeType = $imageFile->getMimeType();

        // ৩. প্রম্পট তৈরি
        $prompt = "Extract the official card title for eBay.com from this image. Use these details. Provide ONLY the title string, no extra text.";

        // ৪. API রিকোয়েস্ট (টেক্সট এবং ইমেজ পার্টস সহ)
        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($url, [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt], // টেক্সট অংশ
                        [
                            'inline_data' => [ // ইমেজ অংশ
                                'mime_type' => $mimeType,
                                'data' => $imageData
                            ]
                        ]
                    ]
                ]
            ]
        ]);

        $result = $response->json();

        // ৫. এরর হ্যান্ডলিং এবং রেসপন্স
        if ($response->failed()) {
            return response()->json(['status' => false, 'error' => $result], $response->status());
        }

        $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? null;

        return response()->json([
            'status' => true,
            'message' => 'Success',
            'data' => [
                'ai_response' => trim($text),
            ],
        ]);
    }

    public function aiSearch4(Request $request)
    {
        $rawText = "PSA 7 Mint Garchomp 057/051 Thunder Knuckle 1st ED 2012 Japanese Graded From JP";

        $apiKey = env('GEMINI_API_KEY');
        $url = "https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

        // AI-কে বলা হচ্ছে যেন সে অপ্রয়োজনীয় শব্দ বাদ দিয়ে শুধু মেইন সার্চ কীওয়ার্ড দেয়
        $prompt = "Extract the main trading card name and set info for eBay search from this text: '{$rawText}'. 
               Exclude PSA grade, 'Mint', or 'Graded From JP'. 
               Only provide the cleaned title.";

        try {
            $response = Http::post($url, [
                'contents' => [['parts' => [['text' => $prompt]]]]
            ]);

            $cleanTitle = $response->json()['candidates'][0]['content']['parts'][0]['text'] ?? $rawText;
            $cleanTitle = trim($cleanTitle);

            // ২. eBay সার্চ ইউআরএল তৈরি করা
            // urlencode ব্যবহার করা হয়েছে যাতে স্পেসগুলো %20 হয়ে যায়
            $ebaySearchUrl = "https://www.ebay.com/sch/i.html?_nkw=" . urlencode($cleanTitle);

            return response()->json([
                'status' => 'success',
                'card_name' => $cleanTitle,
                'ebay_link' => $ebaySearchUrl,
                // আপনি চাইলে এখান থেকে স্ক্র্যাপিং বা API কল করতে পারেন
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function aiSearch5(Request $request)
    {
        // ১. ভ্যালিডেশন: নিশ্চিত করুন যে একটি ইমেজ ফাইল আপলোড করা হয়েছে
        $request->validate([
            'card_image' => 'required|image|max:4096', // ইমেজ ফাইল বাধ্যতামূলক এবং সর্বোচ্চ 4MB
        ]);

        $apiKey = env('GEMINI_API_KEY');

        // সঠিক মডেল এবং ভার্সন ব্যবহার করুন যা মাল্টিমোডাল ইনপুট সাপোর্ট করে
        // gemini-1.5-flash সাধারণত ইমেজ + টেক্সট ইনপুটের জন্য দ্রুত কাজ করে
        $url = "https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

        // ২. ইনপুট ইমেজ ফাইলটি বেস৬৪ (Base64) ফরম্যাটে এনকোড করুন
        $imageFile = $request->file('card_image');
        $imageData = base64_encode(file_get_contents($imageFile->getRealPath()));
        $mimeType = $imageFile->getMimeType();

        // ৩. AI-এর জন্য প্রম্পট তৈরি করুন
        // আপনি ইমেজ এবং টেক্সট ডেটা ব্যবহার করতে চাচ্ছেন, তাই প্রম্পটটি ইমেজের উপর ভিত্তি করে হবে
        // $prompt = "Identify the trading card in this image. Extract the main card name, set information, year, and any relevant edition details (e.g., 1st ED, Japanese). Exclude any grading information (like PSA 7, Mint) Provide only the clean, concise title suitable for an eBay search.";
        $prompt = "Identify the trading card in this image. Extract the main card name, player name if applicable, set information, year. Include any grading information (like PSA 7). Exclude serial number, edition (eg. 1st edition), country such (eg JPN), color (eg. B&W), info such as mint and things such as #001. Provide only the clean, concise title suitable for an eBay search.";

        try {
            // ৪. Gemini API-তে মাল্টিমোডাল রিকোয়েস্ট পাঠান (টেক্সট এবং ইমেজ পার্টস সহ)
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])->post($url, [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt], // এটি আপনার টেক্সট প্রম্পট
                            [
                                'inline_data' => [ // এটি আপনার ইমেজ ডেটা
                                    'mime_type' => $mimeType,
                                    'data' => $imageData
                                ]
                            ]
                        ]
                    ]
                ]
            ]);

            $result = $response->json();

            // ৫. API রেসপন্স হ্যান্ডলিং
            if ($response->failed() || !isset($result['candidates'][0]['content']['parts'][0]['text'])) {
                // এরর বা কোনো উত্তর না পেলে
                $errorMessage = $result['error']['message'] ?? 'Failed to get a response from Gemini API.';
                return response()->json([
                    'status' => 'error',
                    'message' => 'Gemini API call failed.',
                    'details' => $errorMessage,
                    'full_response' => $result // ডিবাগিং এর জন্য পুরো রেসপন্স
                ], $response->status() ?: 500);
            }

            $cleanTitle = $result['candidates'][0]['content']['parts'][0]['text'];
            $cleanTitle = trim($cleanTitle);

            // ৬. eBay সার্চ ইউআরএল তৈরি করুন
            $ebaySearchUrl = "https://www.ebay.com/sch/i.html?_nkw=" . urlencode($cleanTitle);

            return response()->json([
                'status' => 'success',
                'card_name' => $cleanTitle,
                'card_year' => $cardYear,
                'ebay_link' => $ebaySearchUrl,
            ]);
        } catch (\Exception $e) {
            // কোনো অপ্রত্যাশিত এরর হ্যান্ডেল করুন
            return response()->json([
                'status' => 'error',
                'message' => 'An unexpected error occurred: ' . $e->getMessage()
            ], 500);
        }
    }


    public function aiSearch(Request $request)
    {
        // ১. ভ্যালিডেশন
        $request->validate([
            'card_image' => 'required|image|max:4096',
        ]);

        $apiKey = env('GEMINI_API_KEY');

        // Gemini 1.5 Flash দ্রুত এবং মাল্টিমোডাল ইনপুটের জন্য সেরা
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

        // ২. ইমেজ প্রসেসিং
        $imageFile = $request->file('card_image');
        $imageData = base64_encode(file_get_contents($imageFile->getRealPath()));
        $mimeType = $imageFile->getMimeType();

        // ৩. AI প্রম্পট (JSON ফরম্যাট নিশ্চিত করার জন্য)
        $prompt = "Identify the trading card in this image. 
        Extract the following details and provide the response ONLY in JSON format:
        {
          \"title\": \"A clean, concise eBay search title (Name, Player, Set, Grade)\",
          \"year\": \"Only the 4-digit release year (e.g. 1999)\"
        }
        Note: Exclude serial numbers, 1st edition, or country codes unless vital for identification.";

        try {
            // ৪. Gemini API-তে রিকোয়েস্ট পাঠানো
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])->post($url, [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt],
                            [
                                'inline_data' => [
                                    'mime_type' => $mimeType,
                                    'data' => $imageData
                                ]
                            ]
                        ]
                    ]
                ],
                // উত্তর যেন সবসময় JSON থাকে তা নিশ্চিত করা
                'generationConfig' => [
                    'response_mime_type' => 'application/json'
                ]
            ]);

            $result = $response->json();

            // ৫. এরর হ্যান্ডলিং
            if ($response->failed() || !isset($result['candidates'][0]['content']['parts'][0]['text'])) {
                $errorMessage = $result['error']['message'] ?? 'Failed to get a response from Gemini API.';
                return response()->json([
                    'status' => 'error',
                    'message' => $errorMessage
                ], 500);
            }

            // ৬. ডাটা পার্স করা
            $jsonResponse = $result['candidates'][0]['content']['parts'][0]['text'];
            $cardData = json_decode($jsonResponse, true);

            $cleanTitle = $cardData['title'] ?? 'Unknown Card';
            $cardYear = $cardData['year'] ?? 'N/A';

            // ৭. eBay সার্চ ইউআরএল তৈরি
            $ebaySearchUrl = "https://www.ebay.com/sch/i.html?_nkw=" . urlencode($cleanTitle);

            return response()->json([
                'status' => 'success',
                'card_name' => $cleanTitle,
                'card_year' => $cardYear,
                'ebay_link' => $ebaySearchUrl,
                // প্রয়োজনে অরিজিনাল ডাটাও পাঠাতে পারেন
                'raw_ai_data' => $cardData
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Something went wrong: ' . $e->getMessage()
            ], 500);
        }
    }

    public function scrape()
    {
        // ১. ওয়েবসাইটের URL দিন
        $url = 'https://www.ebay.com/sch/i.html?_nkw=pokemon+cards&_sacat=0&_from=R40&rt=nc&LH_Sold=1';

        // ২. Guzzle দিয়ে HTML নিয়ে আসা
        $response = Http::withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
        ])->get($url);

        if ($response->failed()) {
            return "পেজ লোড করা সম্ভব হয়নি!";
        }

        return  $html = $response->body();

        // ৩. DomCrawler-এ HTML পাস করা
        $crawler = new Crawler($html);

        // ৪. নির্দিষ্ট ডাটা ফিল্টার করা (ধরি আমরা দেশের নাম ও রাজধানী নিব)
        $data = $crawler->filter('.country')->each(function (Crawler $node) {
            return [
                'country_name' => $node->filter('.country-name')->text(),
                'capital'      => $node->filter('.country-capital')->text(),
                'population'   => $node->filter('.country-population')->text(),
            ];
        });

        // ৫. ডাটাটি রিটার্ন বা ডাটাবেসে সেভ করা
        return response()->json($data);
    }
}
