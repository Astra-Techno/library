<?php

declare(strict_types=1);

namespace Library;

/**
 * The desk screens' words, in English and Tamil.
 *
 * Each member of staff picks their language on the desk home screen; it is kept
 * in the settings table as desk_lang_<staff id>, so it follows them to any phone.
 * English text is the key; a word with no Tamil yet shows in English.
 */
final class Desk
{
    public const LANGS = ['en' => 'English', 'ta' => 'தமிழ்'];

    private static string $lang = 'en';

    private const TA = [
        // Home and the fixed controls
        'Welcome to the library' => 'நூலகத்திற்கு வரவேற்கிறோம்',
        'What would you like to do?' => 'நீங்கள் என்ன செய்ய விரும்புகிறீர்கள்?',
        'Issue book' => 'புத்தகம் வழங்கு',
        'Return book' => 'புத்தகம் திரும்பப் பெறு',
        'Find book' => 'புத்தகம் தேடு',
        'Members' => 'உறுப்பினர்கள்',
        'Help' => 'உதவி',
        'Back' => 'பின்செல்',
        'Home' => 'முகப்பு',
        'Language' => 'மொழி',
        'Step %d of %d' => 'படி %d / %d',
        'Please wait…' => 'சற்று காத்திருக்கவும்…',
        'Signed in as %s' => '%s ஆக உள்நுழைந்துள்ளீர்கள்',
        'Scan the card, then the books.' => 'அட்டையை, பிறகு புத்தகங்களை ஸ்கேன் செய்யவும்.',
        'Scan the book and confirm.' => 'புத்தகத்தை ஸ்கேன் செய்து உறுதிசெய்யவும்.',
        'Every book, its shelf and who has it.' => 'எல்லாப் புத்தகங்கள், அலமாரி, யாரிடம் உள்ளது.',
        'Cards, borrowed books and new members.' => 'அட்டைகள், எடுத்த புத்தகங்கள், புதிய உறுப்பினர்கள்.',

        // Scanning
        'Scan member card' => 'உறுப்பினர் அட்டையை ஸ்கேன் செய்யவும்',
        'Show the card to the camera, or type the card number.' => 'அட்டையை கேமராவில் காட்டவும், அல்லது அட்டை எண்ணைத் தட்டச்சு செய்யவும்.',
        'Card number, name or phone' => 'அட்டை எண், பெயர் அல்லது தொலைபேசி',
        'Scan with camera' => 'கேமராவில் ஸ்கேன் செய்',
        'Next' => 'அடுத்து',
        'Scan book' => 'புத்தகத்தை ஸ்கேன் செய்யவும்',
        'Show the barcode to the camera, or type the book number or title.' => 'பார்கோடை கேமராவில் காட்டவும், அல்லது புத்தக எண் அல்லது தலைப்பைத் தட்டச்சு செய்யவும்.',
        'Barcode, ISBN or title' => 'பார்கோடு, ISBN அல்லது தலைப்பு',
        'Point the camera at the barcode' => 'கேமராவை பார்கோடை நோக்கிக் காட்டவும்',
        'Could not open the camera. Please type the number.' => 'கேமராவைத் திறக்க முடியவில்லை. எண்ணைத் தட்டச்சு செய்யவும்.',
        'Close camera' => 'கேமராவை மூடு',
        'Pick one' => 'ஒன்றைத் தேர்ந்தெடுக்கவும்',
        'More were found. Type more of the name to see them.' => 'இன்னும் பல கிடைத்தன. அவற்றைக் காண பெயரை இன்னும் தட்டச்சு செய்யவும்.',
        'No member found for "%s".' => '"%s" என்ற உறுப்பினர் கிடைக்கவில்லை.',
        'No book found for "%s".' => '"%s" என்ற புத்தகம் கிடைக்கவில்லை.',
        'Please type something first.' => 'முதலில் எதையாவது தட்டச்சு செய்யவும்.',
        'See all results' => 'எல்லா முடிவுகளையும் காண்க',
        'Nothing matches yet. Keep typing.' => 'இன்னும் எதுவும் பொருந்தவில்லை. தொடர்ந்து தட்டச்சு செய்யவும்.',
        'Suggestions' => 'பரிந்துரைகள்',

        // Issue
        'Books to issue' => 'வழங்க வேண்டிய புத்தகங்கள்',
        'Scan another book, or press Next.' => 'இன்னொரு புத்தகத்தை ஸ்கேன் செய்யவும், அல்லது அடுத்து அழுத்தவும்.',
        'Remove' => 'நீக்கு',
        'Add book' => 'புத்தகம் சேர்',
        'Check and confirm' => 'சரிபார்த்து உறுதிசெய்யவும்',
        'Member' => 'உறுப்பினர்',
        'Books' => 'புத்தகங்கள்',
        'Return by' => 'திருப்பித் தர வேண்டிய நாள்',
        'Confirm issue' => 'வழங்கலை உறுதிசெய்',
        'Cancel' => 'ரத்து செய்',
        'Book issued' => 'புத்தகம் வழங்கப்பட்டது',
        '%d books issued' => '%d புத்தகங்கள் வழங்கப்பட்டன',
        'Print receipt' => 'ரசீது அச்சிடு',
        'Wrong book? Undo' => 'தவறான புத்தகமா? செயல்தவிர்',
        'Issue undone' => 'வழங்கல் ரத்து செய்யப்பட்டது',
        'The books are back on the shelf list.' => 'புத்தகங்கள் மீண்டும் அலமாரிப் பட்டியலில் உள்ளன.',
        'Issue another' => 'இன்னொன்றை வழங்கு',
        'Cannot issue' => 'வழங்க முடியாது',
        'Can take %d more' => 'இன்னும் %d எடுக்கலாம்',
        'This member can take only %d more.' => 'இந்த உறுப்பினர் இன்னும் %d மட்டுமே எடுக்க முடியும்.',
        'This book is already in the list.' => 'இந்தப் புத்தகம் ஏற்கனவே பட்டியலில் உள்ளது.',
        'This book is already issued to %s.' => 'இந்தப் புத்தகம் ஏற்கனவே %s அவர்களுக்கு வழங்கப்பட்டுள்ளது.',
        'This book is kept for %s until %s.' => 'இந்தப் புத்தகம் %s அவர்களுக்காக %s வரை வைக்கப்பட்டுள்ளது.',
        'Receipt' => 'ரசீது',
        'Thank you. Please return on time.' => 'நன்றி. உரிய நேரத்தில் திருப்பித் தரவும்.',

        // Why a member can't borrow
        'This member\'s account is switched off. Switch it on from their page first.' => 'இந்த உறுப்பினர் கணக்கு நிறுத்தப்பட்டுள்ளது. முதலில் அவரது பக்கத்தில் இயக்கவும்.',
        'This member is blocked. Unblock them from their page first.' => 'இந்த உறுப்பினர் தடுக்கப்பட்டுள்ளார். முதலில் அவரது பக்கத்தில் தடையை நீக்கவும்.',
        'This member has %d late books. Ask them to return a book first.' => 'இந்த உறுப்பினரிடம் %d தாமதமான புத்தகங்கள் உள்ளன. முதலில் ஒரு புத்தகத்தைத் திருப்பித் தரச் சொல்லவும்.',
        'This member\'s card ran out on %s. Renew the card first.' => 'இந்த உறுப்பினரின் அட்டை %s அன்று காலாவதியானது. முதலில் அட்டையைப் புதுப்பிக்கவும்.',
        'This member already has %d books, the most allowed.' => 'இந்த உறுப்பினரிடம் ஏற்கனவே %d புத்தகங்கள் உள்ளன. இதுவே அதிகபட்சம்.',

        // Return
        'Borrowed by' => 'எடுத்தவர்',
        'Due back' => 'திருப்பித் தர வேண்டியது',
        'On time' => 'சரியான நேரம்',
        'Due today' => 'இன்று திருப்பித் தர வேண்டும்',
        '1 day late' => '1 நாள் தாமதம்',
        '%d days late' => '%d நாட்கள் தாமதம்',
        'Confirm return' => 'திரும்பப் பெறுதலை உறுதிசெய்',
        'Book returned' => 'புத்தகம் திரும்பப் பெறப்பட்டது',
        'Put it back on shelf %s.' => 'அலமாரி %s-இல் மீண்டும் வைக்கவும்.',
        'Put it back on the shelf.' => 'அலமாரியில் மீண்டும் வைக்கவும்.',
        'Keep this book at the desk for %s. They are waiting for it.' => 'இந்தப் புத்தகத்தை %s அவர்களுக்காக மேசையில் வைக்கவும். அவர்கள் இதற்காகக் காத்திருக்கிறார்கள்.',
        'Return another' => 'இன்னொன்றைத் திரும்பப் பெறு',
        'This book is not issued. It should be on the shelf.' => 'இந்தப் புத்தகம் வழங்கப்படவில்லை. அது அலமாரியில் இருக்க வேண்டும்.',
        'Cannot return' => 'திரும்பப் பெற முடியாது',

        // Find
        'Book title or author' => 'புத்தகத் தலைப்பு அல்லது ஆசிரியர்',
        'Search' => 'தேடு',
        'Speak' => 'பேசவும்',
        'Listening… say the book name' => 'கேட்கிறது… புத்தகப் பெயரைச் சொல்லவும்',
        'Voice search does not work on this phone. Please type.' => 'இந்தத் தொலைபேசியில் குரல் தேடல் இயங்காது. தட்டச்சு செய்யவும்.',
        'AVAILABLE' => 'கிடைக்கும்',
        'ISSUED' => 'வழங்கப்பட்டது',
        'ON HOLD' => 'முன்பதிவில்',
        'Shelf' => 'அலமாரி',
        'Shelf %s' => 'அலமாரி %s',
        'No shelf set' => 'அலமாரி குறிக்கப்படவில்லை',
        'By %s' => 'ஆசிரியர்: %s',
        'Back on %s' => '%s அன்று திரும்பும்',
        'Kept for %s' => '%s அவர்களுக்காக வைக்கப்பட்டது',
        'Issue this book' => 'இந்தப் புத்தகத்தை வழங்கு',
        'Return this book' => 'இந்தப் புத்தகத்தைத் திரும்பப் பெறு',
        'Show more' => 'மேலும் காட்டு',

        // Members
        'Search member' => 'உறுப்பினரைத் தேடு',
        'Add new member' => 'புதிய உறுப்பினர் சேர்',
        'Name' => 'பெயர்',
        'Full name' => 'முழுப் பெயர்',
        'Phone number' => 'தொலைபேசி எண்',
        'Save member' => 'உறுப்பினரைச் சேமி',
        'Member added' => 'உறுப்பினர் சேர்க்கப்பட்டார்',
        'Give this card number to the member.' => 'இந்த அட்டை எண்ணை உறுப்பினரிடம் கொடுக்கவும்.',
        'Card number' => 'அட்டை எண்',
        'Card valid till' => 'அட்டை செல்லுபடி',
        'Borrowed books' => 'எடுத்த புத்தகங்கள்',
        'No books borrowed.' => 'புத்தகம் எதுவும் எடுக்கவில்லை.',
        'Can borrow' => 'எடுக்கலாம்',
        'Cannot borrow' => 'எடுக்க முடியாது',
        'Issue a book' => 'புத்தகம் வழங்கு',
        'Return' => 'திரும்பப் பெறு',

        // Problems
        'Something went wrong' => 'ஏதோ தவறு நடந்துவிட்டது',
        'Try again' => 'மீண்டும் முயலவும்',
        'Not found' => 'கிடைக்கவில்லை',

        // Help
        'How to use' => 'எப்படிப் பயன்படுத்துவது',
        'Issue a book: scan the member card, then scan each book, then press Confirm.' => 'புத்தகம் வழங்க: உறுப்பினர் அட்டையை ஸ்கேன் செய்யவும், பிறகு ஒவ்வொரு புத்தகத்தையும் ஸ்கேன் செய்யவும், பிறகு உறுதிசெய் அழுத்தவும்.',
        'Return a book: scan the book, check the name, then press Confirm.' => 'புத்தகம் திரும்பப் பெற: புத்தகத்தை ஸ்கேன் செய்யவும், பெயரைச் சரிபார்க்கவும், பிறகு உறுதிசெய் அழுத்தவும்.',
        'No camera? Type the number in the big white box.' => 'கேமரா இல்லையா? பெரிய வெள்ளைப் பெட்டியில் எண்ணைத் தட்டச்சு செய்யவும்.',
        'Lost? Press Home at the bottom. Nothing is saved until you press Confirm.' => 'வழி தெரியவில்லையா? கீழே உள்ள முகப்பு அழுத்தவும். உறுதிசெய் அழுத்தும் வரை எதுவும் சேமிக்கப்படாது.',
        'Text size' => 'எழுத்து அளவு',
        'Normal' => 'சாதாரணம்',
        'Bigger' => 'பெரியது',
        'Everything else is in the tabs: Books, Members and More.' => 'மற்ற அனைத்தும் கீழே உள்ள தாவல்களில்: புத்தகங்கள், உறுப்பினர்கள், மேலும்.',
        'Sign out' => 'வெளியேறு',

        // Tabs, Home and the lists (the staff app in Tamil, not only the desk screens)
        'Lend' => 'வழங்கு',
        'More' => 'மேலும்',
        'Lend a book' => 'புத்தகம் வழங்கு',
        'Take back' => 'திரும்பப் பெறு',
        'Today' => 'இன்று',
        'Good morning' => 'காலை வணக்கம்',
        'Good afternoon' => 'மதிய வணக்கம்',
        'Good evening' => 'மாலை வணக்கம்',
        'Late returns' => 'தாமதமான புத்தகங்கள்',
        'Due back today' => 'இன்று திரும்ப வர வேண்டியவை',
        'Keep at the desk' => 'மேசையில் வைக்க வேண்டியவை',
        'Asked to renew' => 'புதுப்பிக்கக் கேட்டவர்கள்',
        'Joined online this week' => 'இந்த வாரம் இணையத்தில் சேர்ந்தவர்கள்',
        'Search books or members' => 'புத்தகம் அல்லது உறுப்பினரைத் தேடு',
        'Title, author or barcode' => 'தலைப்பு, ஆசிரியர் அல்லது பார்கோடு',
        'Name, phone or card number' => 'பெயர், தொலைபேசி அல்லது அட்டை எண்',
        'Add a book' => 'புத்தகம் சேர்',
        'Add a member' => 'உறுப்பினர் சேர்',
        'See all' => 'எல்லாம்',
        'All' => 'எல்லாம்',
        'On the shelf' => 'அலமாரியில்',
        'Lent out' => 'வழங்கப்பட்டவை',
        'Late' => 'தாமதம்',
        'Kept for holds' => 'முன்பதிவுக்கு வைத்தவை',
        'Has books' => 'புத்தகம் உள்ளவர்கள்',
        'Blocked' => 'தடுக்கப்பட்டவர்கள்',
        'Renew soon' => 'விரைவில் புதுப்பிக்க',
        'Joined online' => 'இணையத்தில் சேர்ந்தவர்கள்',
        'Deactivated' => 'நிறுத்தப்பட்டவை',
        'Show' => 'காட்டு',
        'No late books. Every book is on time.' => 'தாமதமான புத்தகம் இல்லை. எல்லாம் சரியான நேரத்தில் உள்ளன.',
        'Library look' => 'நூலகத் தோற்றம்',
        'Library rules' => 'நூலக விதிகள்',
        'Staff' => 'பணியாளர்கள்',
        'Online sign-up' => 'இணையப் பதிவு',
        'Signing in' => 'உள்நுழைவு',
        'Change my PIN' => 'என் PIN-ஐ மாற்று',
        'How the library app works' => 'நூலகச் செயலி எப்படி இயங்குகிறது',
        'Recent searches' => 'சமீபத்திய தேடல்கள்',
        'Clear' => 'அழி',
    ];

    private const DAYS = ['ஞாயிறு', 'திங்கள்', 'செவ்வாய்', 'புதன்', 'வியாழன்', 'வெள்ளி', 'சனி'];
    private const MONTHS = ['ஜனவரி', 'பிப்ரவரி', 'மார்ச்', 'ஏப்ரல்', 'மே', 'ஜூன்', 'ஜூலை', 'ஆகஸ்ட்', 'செப்டம்பர்', 'அக்டோபர்', 'நவம்பர்', 'டிசம்பர்'];

    /**
     * One desk step as a whole page: the step, in its frame (Back, Step 1 of 3),
     * inside the app's own layout so the menu and tabs stay on every screen.
     *
     * @param array<string, mixed> $vars
     */
    public static function page(string $view, array $vars): string
    {
        $vars += ['lang' => self::lang(), 'nav' => 'home'];
        $inner = View::partial('desk/frame', $vars + ['content' => View::partial($view, $vars)]);
        return View::partial('layout', ['content' => $inner] + $vars);
    }

    public static function setLang(string $lang): void
    {
        self::$lang = isset(self::LANGS[$lang]) ? $lang : 'en';
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    /** The words in the chosen language, with any %s and %d filled in. */
    public static function t(string $en, mixed ...$args): string
    {
        $text = self::$lang === 'ta' ? (self::TA[$en] ?? $en) : $en;
        return $args ? vsprintf($text, $args) : $text;
    }

    /** The same words in the other language, for the small second line on the big buttons. */
    public static function other(string $en): string
    {
        return self::$lang === 'ta' ? $en : (self::TA[$en] ?? $en);
    }

    /** True when every desk word has a Tamil version (the tests check this). */
    public static function hasTamil(string $en): bool
    {
        return isset(self::TA[$en]);
    }

    /** "Sunday, 27 December" or "ஞாயிறு, 27 டிசம்பர்"; the year shows when it is not this year. */
    public static function date(?string $date): string
    {
        $ts = $date ? strtotime($date) : false;
        if ($ts === false) {
            return (string) $date;
        }
        $year = date('Y', $ts) === date('Y') ? '' : ' ' . date('Y', $ts);
        if (self::$lang === 'ta') {
            return self::DAYS[(int) date('w', $ts)] . ', ' . date('j', $ts) . ' ' . self::MONTHS[(int) date('n', $ts) - 1] . $year;
        }
        return date('l, j F', $ts) . $year;
    }

    /** "On time", "Due today" or "3 days late" for a loan's due date. */
    public static function lateness(string $dueOn): array
    {
        $late = days_between($dueOn, today());
        if ($late > 0) {
            return ['key' => 'late', 'days' => $late, 'label' => $late === 1 ? self::t('1 day late') : self::t('%d days late', $late)];
        }
        return $late === 0
            ? ['key' => 'today', 'days' => 0, 'label' => self::t('Due today')]
            : ['key' => 'ok', 'days' => 0, 'label' => self::t('On time')];
    }

    /** Why the member can't borrow, in the chosen language. */
    public static function borrowProblem(?array $p): ?string
    {
        if ($p === null) {
            return null;
        }
        return match ($p['key']) {
            'inactive' => self::t('This member\'s account is switched off. Switch it on from their page first.'),
            'blocked' => self::t('This member is blocked. Unblock them from their page first.'),
            'late' => self::t('This member has %d late books. Ask them to return a book first.', $p['n']),
            'expired' => self::t('This member\'s card ran out on %s. Renew the card first.', self::date($p['date'])),
            'full' => self::t('This member already has %d books, the most allowed.', $p['n']),
            default => (string) $p['text'],
        };
    }

    /** AVAILABLE, ISSUED or ON HOLD, with a line under it. */
    public static function bookState(array $book): array
    {
        if (!empty($book['loan_id'])) {
            return ['key' => 'issued', 'label' => self::t('ISSUED'), 'line' => self::t('Back on %s', self::date((string) $book['due_on']))];
        }
        if (!empty($book['hold_id'])) {
            return ['key' => 'held', 'label' => self::t('ON HOLD'), 'line' => self::t('Kept for %s', (string) $book['hold_member_name'])];
        }
        return ['key' => 'free', 'label' => self::t('AVAILABLE'), 'line' => ''];
    }
}
