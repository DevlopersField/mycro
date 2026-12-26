<?php
/**
 * Example dialogues: one customer line and one reply, in three languages.
 *
 * The ready-made ones only show how the bot talks. When the Owner changes or adds one, its reply is used
 * in place of a ready-made sentence, never in place of CRM facts, a booking, STOP or a hand-over.
 */
if (!defined('ABSPATH')) { exit; }

/** topic => [title, used as a live reply?] */
function mycrms_bot_topics(): array {
    return ['greeting'=>['Greeting',true],'need'=>['Requirement',false],'match'=>['Property match',false],'no_match'=>['No match',false],'price'=>['Price',false],'location'=>['Location',false],
        'visit'=>['Site visit',true],'callback'=>['Call back',true],'deal'=>['Price talk',false],'closing'=>['Closing',true],'other'=>['Other question',true]];
}
/** id => [topic, [customer: English, Hindi, Hinglish], [reply: English, Hindi, Hinglish]] */
function mycrms_bot_example_list(): array {
    return [
    'hello'=>['greeting',['Hello','नमस्ते','Namaste'],
        ["Hi {name}! I'm from the {business} team. Which area are you looking in?",'नमस्ते {name}! मैं {business} की टीम से बात कर रहा हूँ। आपको किस इलाके में प्रॉपर्टी चाहिए?','Namaste {name}! Main {business} ki team se baat kar raha hoon. Aapko kis area mein property chahiye?']],
    'need_flat'=>['need',['I am looking for a flat','मुझे फ्लैट चाहिए','Mujhe flat chahiye'],
        ['Sure {name}. Which area do you prefer?','ज़रूर {name}। किस इलाके में चाहिए?','Zaroor {name}. Kis area mein chahiye?']],
    'need_size'=>['need',['I need a flat for my family','परिवार के लिए घर चाहिए','Family ke liye ghar chahiye'],
        ['Nice. How many bedrooms do you need?','बहुत अच्छा। कितने कमरे चाहिए?','Bahut accha. Kitne bedroom chahiye?']],
    'need_budget'=>['need',['I am not sure about the budget','बजट अभी तय नहीं है','Budget abhi fix nahi hai'],
        ['No problem. What is the highest amount you are comfortable with?','कोई बात नहीं। ज़्यादा से ज़्यादा कितना ठीक रहेगा?','Koi baat nahi. Zyada se zyada kitna theek rahega?']],
    'match'=>['match',['Do you have something in my budget?','मेरे बजट में कुछ है?','Mere budget mein kuch hai?'],
        ['Yes {name}, these fit what you asked for. Which one do you like?','जी {name}, ये आपकी ज़रूरत के हिसाब से हैं। कौन सा पसंद आया?','Ji {name}, yeh aapki requirement ke hisaab se hain. Kaunsa pasand aaya?']],
    'more'=>['match',['Tell me more about the first one','पहले वाले के बारे में बताइए','Pehle wale ke baare mein batao'],
        ['Sure, here are the details. Would you like to visit it?','ज़रूर, यह रही जानकारी। क्या आप इसे देखने आना चाहेंगे?','Zaroor, yeh rahi details. Kya aap ise dekhne aana chahenge?']],
    'no_match'=>['no_match',['Do you have anything in another city?','किसी और शहर में कुछ है?','Kisi aur city mein kuch hai?'],
        ['Not right now, {name}. Shall our team call you when something suitable comes?','अभी नहीं है, {name}। सही विकल्प आने पर क्या हमारी टीम कॉल करे?','Abhi nahi hai, {name}. Sahi option aane par kya hamari team call kare?']],
    'price'=>['price',['What is the price?','इसकी कीमत क्या है?','Iska price kya hai?'],
        ['Sharing the price from our list. Would you like to visit it?','हमारी लिस्ट से कीमत भेज रहे हैं। क्या आप इसे देखना चाहेंगे?','Hamari list se price bhej rahe hain. Kya aap ise dekhna chahenge?']],
    'location'=>['location',['Where is it?','यह कहाँ है?','Yeh kahan hai?'],
        ['Sharing the location. Would you like to come and see it?','लोकेशन भेज रहे हैं। क्या आप देखने आना चाहेंगे?','Location bhej rahe hain. Kya aap dekhne aana chahenge?']],
    'visit'=>['visit',['I want to visit','मुझे विज़िट करना है','Mujhe visit karna hai'],
        ['Great {name}. Which day and time suit you?','बहुत अच्छा {name}। कौन सा दिन और समय ठीक रहेगा?','Bahut accha {name}. Kaunsa din aur time theek rahega?']],
    'visit_family'=>['visit',['Can I visit with my family?','क्या परिवार के साथ विज़िट कर सकते हैं?','Kya family ke saath visit kar sakte hain?'],
        ['Of course. Which day and time suit all of you?','बिल्कुल। आप सबके लिए कौन सा दिन और समय ठीक रहेगा?','Bilkul. Aap sabke liye kaunsa din aur time theek rahega?']],
    'callback'=>['callback',['Please call me','मुझे कॉल कीजिए','Mujhe call karo'],
        ['Sure {name}. What time should we call you?','ज़रूर {name}। किस समय कॉल करें?','Zaroor {name}. Kis time call karein?']],
    'deal'=>['deal',['Can you reduce the price?','दाम कुछ कम होगा?','Price kuch kam hoga?'],
        ['Our team handles price talks. I am passing this to them now.','रेट की बात हमारी टीम करती है। आपकी बात उन्हें दे रहे हैं।','Rate ki baat hamari team karti hai. Aapki baat unhe de rahe hain.']],
    'later'=>['closing',['Not now','अभी नहीं','Abhi nahi'],
        ['No problem {name}. Message us here anytime.','कोई बात नहीं {name}। जब चाहें यहीं मैसेज कीजिए।','Koi baat nahi {name}. Jab chahein yahin message kijiye.']],
    'thanks'=>['closing',['Thank you','धन्यवाद','Dhanyavaad'],
        ["You're welcome {name}! Message us here anytime.",'आपका स्वागत है {name}! जब चाहें यहीं मैसेज कीजिए।','Aapka swagat hai {name}! Jab chahein yahin message kijiye.']],
    'bye'=>['closing',['Bye','बाय','Bye ji, kal baat karte hain'],
        ['Bye {name}, have a good day!','नमस्ते {name}, आपका दिन अच्छा रहे!','Namaste {name}, aapka din accha rahe!']],
    ];
}
function mycrms_bot_example_defaults(): array {
    static $out = null;
    if ($out === null) {
        $langs = ['en','hi','hinglish']; $out = [];
        foreach (mycrms_bot_example_list() as $id => [$topic, $say, $reply]) { $out[$id] = ['topic'=>$topic,'say'=>array_combine($langs, $say),'reply'=>array_combine($langs, $reply)]; }
    }
    return $out;
}
/** Every example in use: the ready-made ones with the Owner's changes on top. $own = saved examples. */
function mycrms_bot_examples(array $own): array {
    return array_filter(array_merge(mycrms_bot_example_defaults(), $own), static fn($e) => is_array($e) && empty($e['gone']));
}
/** The first problem in an example, or ''. */
function mycrms_bot_example_problem(array $e): string {
    if (!isset(mycrms_bot_topics()[$e['topic'] ?? ''])) { return 'Choose what the example is about.'; }
    $pair = false;
    foreach (['en','hi','hinglish'] as $l) {
        $say = (string) ($e['say'][$l] ?? ''); $reply = (string) ($e['reply'][$l] ?? '');
        if (($say === '') !== ($reply === '')) { return 'Write both the customer’s line and the reply in each language you use.'; }
        $pair = $pair || $say !== '';
        if ($bad = mycrms_bot_problem($reply, MYCRMS_BOT_TOKENS)) { return $bad; }
    }
    return $pair ? '' : 'Write the example in at least one language.';
}
/** True when the customer wrote nearly the same words as the example. A "not" on one side only is a different message. */
function mycrms_bot_example_hit(string $say, string $text): bool {
    $a = trim(mycrms_bot_flat($say)); $b = trim(mycrms_bot_flat($text));
    if ($a === '' || $a === $b) { return $a !== ''; }
    $x = array_unique(explode(' ', $a)); $y = array_unique(explode(' ', $b)); $not = 'no|not|dont|don|cant|never|nahi|nahin|nhi|mat|नहीं|मत|ना';
    return count($x) >= 3 && !array_diff($x, $y) && count($y) <= count($x) + 2 && (mycrms_bot_has($a, $not) === '') === (mycrms_bot_has($b, $not) === '');
}
/** Puts the Owner's example reply in place of the ready-made sentence it matches. Everything else in $r stays. */
function mycrms_bot_apply_example(string $text, array $state, array $r): array {
    $key = ['greet'=>'greet','close'=>'close','declined'=>'ok_no','sell'=>'sell','visit_ask'=>'visit_when','callback_ask'=>'cb_when','fallback'=>'','escalate_unknown'=>''][$r['intent']] ?? null;
    if ($key === null || !($own = mycrms_bot_active()['examples'])) { return $r; }
    $lang = $r['lang']; $inv = null;
    $name = mycrms_bot_first_name((string) ($r['name'] ?? ''));
    foreach ($own as $id => $e) {
        if (!is_array($e) || !empty($e['gone']) || !(mycrms_bot_topics()[$e['topic'] ?? ''][1] ?? false)) { continue; }
        $say = trim((string) ($e['reply'][$lang] ?? ''));
        if ($say === '' || !mycrms_bot_example_hit((string) ($e['say'][$lang] ?? ''), $text)) { continue; }
        $inv = $inv ?? mycrms_bot_inventory();
        if (!mycrms_bot_sayable($say, $inv, true)) { continue; }
        $body = mycrms_bot_fill($say, ['name'=>$name]);
        if ($key !== '') {
            $ready = $key === 'greet' ? mycrms_bot_own('greeting', 'greet', $lang, ['name'=>$name]) : mycrms_bot_t($key, $lang, ['name'=>$name]);
            if (!str_starts_with($r['body'], $ready)) { continue; } // the bot is saying something else here
            $body .= substr($r['body'], strlen($ready)); // keeps the visit timing note
        }
        $r = mycrms_bot_reword($r, $body, $state);
        $r['example'] = (string) $id;
        if ($key === '') { // it was not understood; now it is
            $r['intent'] = 'fallback'; $r['escalate'] = false; $r['state']['miss'] = 0; $r['state']['ask'] = (string) ($state['ask'] ?? '');
            $r['do'] = array_values(array_filter($r['do'], static fn($d) => $d[0] !== 'unanswered'));
        }
        break;
    }
    return $r;
}
