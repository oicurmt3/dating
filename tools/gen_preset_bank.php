<?php
declare(strict_types=1);

$pairs = [
    ['icebreaker', 'hello', 'Hi! Your profile caught my eye — keen to chat.', 'Hi! Good to hear from you.', 'Hello — happy to connect.'],
    ['icebreaker', 'week_going', 'Nice to match with you. How is your week going?', 'Going well, thanks — how about yours?', 'Not bad — hoping to chat more this week.'],
    ['icebreaker', 'wa_hello', 'Hello from WA! I liked what I saw on your profile.', 'Thanks — I liked yours too.', 'Hi from WA as well — nice to match.'],
    ['icebreaker', 'common_ground', 'Good to connect — we seem to have a few things in common.', 'I noticed that too!', 'Yes — a few overlaps stood out to me.'],
    ['icebreaker', 'say_hello', 'Hi there. I thought I would say hello first.', 'Glad you did — hello back!', 'Hi — thanks for reaching out.'],
    ['icebreaker', 'genuine', 'Your profile comes across as genuine — hello!', 'Thank you — yours does too.', 'I appreciate that — you seem genuine as well.'],
    ['question', 'weekends', 'What do you enjoy doing on weekends?', 'I love getting outdoors when I can.', 'Mostly relaxing — coffee, friends, and downtime.'],
    ['question', 'perth_spot', 'Favourite spot in Perth or nearby WA?', 'The coastline and southern trips are hard to beat.', 'Local cafes and markets around Perth for me.'],
    ['question', 'coffee_beach', 'Coffee walk or beach day — which do you prefer?', 'Coffee walk — great for a chat.', 'Beach day when the weather is good.'],
    ['question', 'hobbies', 'What hobbies are you most into right now?', 'Fitness and getting outdoors lately.', 'Reading, cooking, and a few creative hobbies.'],
    ['question', 'hidden_gems', 'Any hidden gems around Perth you would recommend?', 'A few favourite walks and coffee spots.', 'Happy to swap recommendations in chat.'],
    ['question', 'morning_night', 'Are you more of a morning person or a night owl?', 'Definitely a morning person.', 'Night owl — I come alive later in the day.'],
    ['question', 'sunny_day', 'What is your ideal way to spend a sunny day?', 'Outside — walk, swim, or sit in the sun.', 'Something relaxed with good company.'],
    ['question', 'connection_type', 'What kind of connection are you hoping to find here?', 'Something genuine and worth taking slowly.', 'A real connection — friendship or more, time will tell.'],
    ['interest', 'share_interest', 'I share that interest too — would love to hear more.', 'Happy to tell you more — ask anytime.', 'Me too — we should compare notes.'],
    ['interest', 'hobby_origin', 'That hobby sounds great. How did you get into it?', 'A friend got me started years ago.', 'I picked it up during a phase and never stopped.'],
    ['interest', 'lifestyle', 'We seem to have similar lifestyle preferences.', 'I thought so too when I read your profile.', 'Yes — a few things lined up for me.'],
    ['interest', 'interests_stood_out', 'Your interests stood out to me on your profile.', 'Thanks — a few of yours caught my eye too.', 'Glad something stood out — happy to chat about them.'],
    ['interest', 'learn_more', 'I would enjoy learning more about what you are into.', 'Happy to share — what would you like to know?', 'Sure — feel free to ask me anything.'],
    ['interest', 'similar_tastes', 'Looks like we might get along — similar tastes.', 'I hope so — you seem easy to talk to.', 'Fingers crossed — so far so good.'],
    ['positive', 'down_to_earth', 'You seem really down to earth.', 'Thank you — I try to keep it real.', 'That means a lot — you seem the same.'],
    ['positive', 'thoughtful_profile', 'I appreciate how thoughtful your profile is.', 'Thanks — I put some care into it.', 'I appreciate you saying that.'],
    ['positive', 'genuine_connect', 'Nice to connect with someone who seems genuine.', 'Likewise — good vibes so far.', 'Same here — refreshing to match.'],
    ['positive', 'enjoying_chat', 'Thanks for chatting — I am enjoying getting to know you.', 'Me too — hope we keep talking.', 'Same — this has been nice.'],
    ['reply', 'same_here', 'Same here!', 'Glad we are on the same page.', 'Good to know.'],
    ['reply', 'tell_more', 'That sounds lovely — tell me more when you can.', 'I will — happy to share more soon.', 'Will do — what would you like to know first?'],
    ['reply', 'glad_matched', 'I am glad we matched.', 'Me too — glad we connected.', 'Same — looking forward to chatting more.'],
    ['meetup', 'public_meet', 'Happy to meet in a public place when we both feel comfortable.', 'That works for me — no rush.', 'Agreed — public and comfortable is best.'],
    ['meetup', 'chat_longer', 'Would you like to keep chatting here for a little longer first?', 'Yes — happy to chat more here first.', 'Sure — preset chat is a good start.'],
    ['swap', 'swap_ready', 'I am happy to arrange a messenger username swap when you feel ready.', 'Sounds good — let me know when you want to propose a time.', 'I am open to that when we both feel ready.'],
];

$rows = [];
foreach ($pairs as [$cat, $slug, $q, $r1, $r2]) {
    foreach ([['question', 1, $q], ['reply', 2, $r1], ['reply', 3, $r2]] as [$role, $sort, $text]) {
        $escaped = str_replace("'", "''", $text);
        $rows[] = "('{$cat}', '{$role}', '{$slug}', '{$escaped}', {$sort}, 1)";
    }
}

$out = "-- Sandgroper Date preset message bank (90 rows: 30 questions + 60 replies)\n";
$out .= "-- Run after migration_preset_messages_schema.sql\n\n";
$out .= "INSERT INTO preset_messages (category, preset_role, pair_slug, text, sort_order, active) VALUES\n";
$out .= implode(",\n", $rows) . ";\n";

$path = dirname(__DIR__) . '/migration_preset_messages_bank.sql';
file_put_contents($path, $out);
echo "Wrote {$path} (" . count($rows) . " rows)\n";
