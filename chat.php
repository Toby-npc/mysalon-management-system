<?php
// chat.php (no API key version): keyword-based replies
header("Content-Type: application/json; charset=utf-8");

$input    = json_decode(file_get_contents("php://input"), true);
$messages = $input["messages"] ?? [];
$last     = strtolower(trim((string)(end($messages)["content"] ?? "")));

// [ keywords, answer ]. The first rule that matches wins.
$rules = [
    [["hour", "open", "close", "opening"],
     "We're open Mon-Sat, 10am-8pm, and closed on Sunday."],

    [["price", "cost", "how much", "rate", "haircut", "colour", "color", "treatment", "styling", "service" , "prices", "Services"],
     "Our services: Haircut RM40, Hair colouring from RM120, Treatment RM80, Styling RM60. See the Services page for details."],

    [["book", "appointment", "reserve", "slot"],
     "You can book on our Booking page. Please sign in first, then choose your service, date and time."],

    [["cancel", "reschedule", "change my"],
     "You can view or cancel your appointment on the My Booking page. Please cancel at least 24 hours before."],

    [["contact", "email", "phone", "call", "address", "location", "where"],
     "You can reach us at lynkarc440@gmail.com."],

    [["thank"],
     "You're welcome! Is there anything else I can help with?"],

    [["hello", "hi", "hey", "good morning", "good afternoon"],
     "Hi! I'm Kasane Teto, MySalon's assistant. Ask me about our services, prices, opening hours, or how to book."],
];

$reply = "Sorry, I'm not sure about that. Please email lynkarc440@gmail.com and our team will help you.";

foreach ($rules as [$words, $answer]) {
    foreach ($words as $w) {
        if (preg_match('/\b' . preg_quote($w, '/') . '/', $last)) {
            $reply = $answer;
            break 2;
        }
    }
}

echo json_encode(["reply" => $reply]);
