<?php

namespace App\Services\SportsData\Support;

use App\Services\SportsData\Exceptions\ProviderException;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\Log;

/**
 * Wikipedia (va shunga o'xshash) HTML jadvallarini o'qiydigan parser.
 *
 * Wikipedia HTML'i nopok: yopilmagan teglar, <sup>[a]</sup> izohlari,
 * colspan/rowspan bilan birlashtirilgan katakchalar, unicode minus ("−"),
 * nbsp va har xil tilda yozilgan ustun sarlavhalari. Shuning uchun:
 *
 *   - libxml xatolari ichki rejimga o'tkaziladi (loadHTML yiqilmaydi),
 *   - jadval avval TO'LIQ TO'RGA (grid) yoyiladi — colspan/rowspan hisobga olinadi,
 *   - sarlavhalar ingliz/o'zbek/rus variantlaridan yagona kalitga keltiriladi,
 *   - raqamlar xavfsiz int'ga aylantiriladi ("+14" => 14, "−14" => -14, "—" => 0).
 *
 * Bu klass hech qanday modelga (League/Team) bog'liq emas — faqat matn qaytaradi.
 */
class HtmlTableParser
{
    /**
     * Har xil tildagi ustun sarlavhalarining yagona kalitga moslashuvi.
     *
     * DIQQAT — lotin "O" (O'yin) va kirill "О" (Очки) HAR XIL belgilar,
     * shuning uchun ikkalasi ham alohida kalit sifatida turibdi va
     * bir-birini bosmaydi. Xuddi shunday lotin "P" (Played) va kirill "П"
     * (Поражения) ham.
     *
     * @var array<string, string>
     */
    protected const HEADER_MAP = [
        // ── Ochko / Points / Очки ──
        'pts' => 'points', 'pt' => 'points', 'points' => 'points', 'point' => 'points',
        'ochko' => 'points', 'ochkolar' => 'points', "o'chko" => 'points',
        'ball' => 'points', 'ballar' => 'points',
        'о' => 'points', 'очки' => 'points', 'очк' => 'points', 'оч' => 'points',

        // ── O'yin / Played / Игры ──
        'p' => 'played', 'pld' => 'played', 'pl' => 'played', 'played' => 'played',
        'mp' => 'played', 'gp' => 'played', 'matches' => 'played', 'games' => 'played',
        'o' => 'played', "o'yin" => 'played', 'oyin' => 'played', "o'yinlar" => 'played',
        'и' => 'played', 'игры' => 'played', 'матчи' => 'played', 'игр' => 'played',

        // ── G'alaba / Won / Выигрыши ──
        'w' => 'won', 'won' => 'won', 'win' => 'won', 'wins' => 'won',
        'g' => 'won', "g'alaba" => 'won', 'galaba' => 'won', "g'alabalar" => 'won',
        'в' => 'won', 'выигрыши' => 'won', 'победы' => 'won',

        // ── Durang / Drawn / Ничьи ──
        'd' => 'drawn', 'drawn' => 'drawn', 'draw' => 'drawn', 'draws' => 'drawn',
        'tied' => 'drawn', 'durang' => 'drawn', 'duranglar' => 'drawn',
        'н' => 'drawn', 'ничьи' => 'drawn',

        // ── Mag'lubiyat / Lost / Поражения ──
        'l' => 'lost', 'lost' => 'lost', 'loss' => 'lost', 'losses' => 'lost',
        'm' => 'lost', "mag'lubiyat" => 'lost', 'maglubiyat' => 'lost',
        "mag'lubiyatlar" => 'lost',
        'п' => 'lost', 'поражения' => 'lost',

        // ── Urilgan gol / Goals for / Забитые ──
        'gf' => 'goals_for', 'f' => 'goals_for', 'for' => 'goals_for',
        'scored' => 'goals_for', 'ug' => 'goals_for', 'urilgan' => 'goals_for',
        'urilgan gol' => 'goals_for',
        'зм' => 'goals_for', 'зг' => 'goals_for', 'забитые' => 'goals_for',

        // ── O'tkazilgan gol / Goals against / Пропущенные ──
        'ga' => 'goals_against', 'a' => 'goals_against', 'against' => 'goals_against',
        'conceded' => 'goals_against', 'og' => 'goals_against',
        "o'tkazilgan" => 'goals_against', "o'tkazilgan gol" => 'goals_against',
        'пм' => 'goals_against', 'пг' => 'goals_against', 'пропущенные' => 'goals_against',

        // ── Gol farqi / Goal difference / Разница ──
        'gd' => 'goal_diff', 'dif' => 'goal_diff', 'diff' => 'goal_diff',
        'difference' => 'goal_diff', 'goal difference' => 'goal_diff',
        '+/-' => 'goal_diff', '±' => 'goal_diff',
        'farq' => 'goal_diff', 'gol farqi' => 'goal_diff',
        'рм' => 'goal_diff', 'рг' => 'goal_diff', 'разница' => 'goal_diff',

        // ── Jamoa / Team / Команда ──
        'team' => 'team', 'teams' => 'team', 'club' => 'team', 'clubs' => 'team',
        'jamoa' => 'team', 'komanda' => 'team', 'klub' => 'team',
        'команда' => 'team', 'клуб' => 'team',

        // ── O'rin / Position / Место ──
        'pos' => 'position', 'position' => 'position', 'rank' => 'position',
        '#' => 'position', 'no' => 'position', '№' => 'position',
        "o'rin" => 'position', 'orin' => 'position', 'место' => 'position',
    ];

    /**
     * Shu kalitlar int'ga aylantiriladi, qolganlari matn bo'lib qoladi.
     *
     * @var array<int, string>
     */
    protected const NUMERIC_COLUMNS = [
        'position', 'played', 'won', 'drawn', 'lost',
        'goals_for', 'goals_against', 'goal_diff', 'points',
    ];

    /** Cheksiz tsikldan himoya — bitta qatordagi maksimal ustun soni. */
    protected const MAX_COLUMNS = 200;

    /** Matndan olib tashlanadigan "shovqin" teglari. */
    protected const JUNK_TAGS = ['sup', 'style', 'script', 'noscript'];

    /** Matndan olib tashlanadigan "shovqin" klasslari (Wikipedia ichki elementlari). */
    protected const JUNK_CLASSES = ['reference', 'mw-editsection', 'sortkey', 'noprint'];

    /* ─────────────────────────────────────────────────────
     * Ommaviy API
     * ───────────────────────────────────────────────────── */

    /**
     * HTML ichidan birinchi mos jadvalni o'qib, qatorlar massivini qaytaradi.
     * Har bir qator: [ustun kaliti => qiymat].
     *
     * $tableSelector — soddalashtirilgan CSS selektor: "table.wikitable",
     * "#standings table", ".wikitable.sortable". "/" yoki "(" bilan boshlansa
     * tayyor XPath deb qabul qilinadi.
     *
     * @return array<int, array<string, int|string>>
     *
     * @throws ProviderException Jadval topilmasa (manba tuzilmasi o'zgargan)
     */
    public function parse(string $html, string $tableSelector = 'table'): array
    {
        [$xpath, $tables] = $this->locate($html, $tableSelector);

        if ($tables === []) {
            $exception = ProviderException::tableNotFound($tableSelector, [
                'html_length' => strlen($html),
            ]);

            Log::error('HtmlTableParser: kutilgan jadval topilmadi', $exception->context());

            throw $exception;
        }

        return $this->rowsFrom($tables[0], $xpath);
    }

    /**
     * parse() ning otmaydigan varianti — jadval topilmasa bo'sh massiv
     * qaytaradi, lekin baribir Log'ga YOZADI (jim qolmaydi).
     *
     * @return array<int, array<string, int|string>>
     */
    public function tryParse(string $html, string $tableSelector = 'table'): array
    {
        try {
            return $this->parse($html, $tableSelector);
        } catch (ProviderException $e) {
            Log::warning('HtmlTableParser: tryParse jadvalni o\'qiy olmadi', $e->context());

            return [];
        }
    }

    /**
     * Selektorga mos HAMMA jadvallarni o'qiydi.
     * Qaytadi: har bir element — bitta jadvalning qatorlari.
     *
     * @return array<int, array<int, array<string, int|string>>>
     */
    public function parseAll(string $html, string $tableSelector = 'table'): array
    {
        [$xpath, $tables] = $this->locate($html, $tableSelector);

        $result = [];

        foreach ($tables as $table) {
            $result[] = $this->rowsFrom($table, $xpath);
        }

        return $result;
    }

    /**
     * Matnni xavfsiz int'ga aylantirish.
     *
     *   "+14"  => 14
     *   "−14"  => -14   (U+2212 unicode minus — Wikipedia aynan shuni ishlatadi)
     *   "–14"  => -14   (en dash)
     *   "—"    => 0
     *   ""     => 0
     *   "1 234" / "1,234" => 1234
     */
    public function toInt(string|int|float|null $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        if ($value === null) {
            return 0;
        }

        $text = $this->normalizeText($value);

        // Barcha "chiziqcha" variantlarini oddiy minusga keltiramiz
        $text = str_replace(
            ["\u{2212}", "\u{2013}", "\u{2014}", "\u{2015}", "\u{FE63}", "\u{FF0D}"],
            '-',
            $text,
        );

        // Ming ajratgichlar (nuqtaga tegmaymiz — u kasr belgisi bo'lishi mumkin)
        $text = str_replace([' ', ','], '', $text);

        // "—" yoki bo'sh katak shu yerda 0 bo'lib qoladi: raqam umuman yo'q
        if (! preg_match('/-?\d+/', $text, $matches)) {
            return 0;
        }

        return (int) $matches[0];
    }

    /* ─────────────────────────────────────────────────────
     * DOM yuklash va jadvalni topish
     * ───────────────────────────────────────────────────── */

    /**
     * @return array{0: DOMXPath, 1: array<int, DOMElement>}
     */
    protected function locate(string $html, string $tableSelector): array
    {
        $xpath = $this->loadDocument($html);
        $nodes = @$xpath->query($this->selectorToXPath($tableSelector));

        $tables = [];

        if ($nodes !== false && $nodes !== null) {
            foreach ($nodes as $node) {
                // Selektor <table> ni emas, uning ichidagi elementni topgan bo'lishi
                // mumkin — shuning uchun eng yaqin <table> ga ko'tarilamiz
                $table = $node instanceof DOMElement && strtolower($node->nodeName) === 'table'
                    ? $node
                    : $this->closestTable($node);

                if ($table instanceof DOMElement && ! in_array($table, $tables, true)) {
                    $tables[] = $table;
                }
            }
        }

        return [$xpath, $tables];
    }

    /**
     * HTML'ni DOMDocument'ga yuklash.
     * Wikipedia HTML'i nopok — libxml xatolari ichki rejimga o'tkaziladi,
     * aks holda har bir yopilmagan teg uchun PHP warning chiqadi.
     */
    protected function loadDocument(string $html): DOMXPath
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $document = new DOMDocument;

        if (trim($html) !== '') {
            /*
             * XML encoding prefiksi — loadHTML ni UTF-8 ni to'g'ri o'qishga
             * majburlaydigan klassik usul (mb_convert_encoding bilan
             * 'HTML-ENTITIES' PHP 8.2+ da eskirgan).
             */
            $document->loadHTML(
                '<?xml encoding="UTF-8" ?>'.$html,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            );
        }

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    /**
     * Eng yaqin <table> ajdodini topish.
     */
    protected function closestTable(?DOMNode $node): ?DOMElement
    {
        while ($node instanceof DOMNode) {
            if ($node instanceof DOMElement && strtolower($node->nodeName) === 'table') {
                return $node;
            }

            $node = $node->parentNode;
        }

        return null;
    }

    /* ─────────────────────────────────────────────────────
     * Soddalashtirilgan CSS → XPath
     * ───────────────────────────────────────────────────── */

    protected function selectorToXPath(string $selector): string
    {
        $selector = trim($selector);

        if ($selector === '') {
            return '//table';
        }

        // Tayyor XPath berilgan bo'lsa — tegmaymiz
        if (str_starts_with($selector, '/') || str_starts_with($selector, '(')) {
            return $selector;
        }

        $parts = preg_split('/\s+/', $selector) ?: [];
        $xpath = '';

        foreach ($parts as $token) {
            // ">" (bevosita farzand) ni ham oddiy avlod deb qabul qilamiz —
            // Wikipedia tuzilmasi uchun bu yetarli
            if ($token === '' || $token === '>') {
                continue;
            }

            $xpath .= '//'.$this->tokenToXPath($token);
        }

        return $xpath !== '' ? $xpath : '//table';
    }

    protected function tokenToXPath(string $token): string
    {
        $tag = '*';
        $predicates = [];

        if (preg_match('/^[a-zA-Z][\w-]*/', $token, $match)) {
            $tag = strtolower($match[0]);
        }

        if (preg_match_all('/#([\w-]+)/', $token, $ids)) {
            foreach ($ids[1] as $id) {
                $predicates[] = '@id='.$this->xpathLiteral($id);
            }
        }

        // Klass tekshiruvi: "wikitable" "wikitable-foo" ga noto'g'ri mos
        // kelmasligi uchun bo'shliqlar bilan o'rab solishtiramiz
        if (preg_match_all('/\.([\w-]+)/', $token, $classes)) {
            foreach ($classes[1] as $class) {
                $predicates[] = "contains(concat(' ', normalize-space(@class), ' '), "
                    .$this->xpathLiteral(" {$class} ").')';
            }
        }

        if (preg_match_all('/\[([\w-]+)(?:=["\']?([^\]"\']*)["\']?)?\]/', $token, $attrs, PREG_SET_ORDER)) {
            foreach ($attrs as $attr) {
                $predicates[] = isset($attr[2]) && $attr[2] !== ''
                    ? '@'.$attr[1].'='.$this->xpathLiteral($attr[2])
                    : '@'.$attr[1];
            }
        }

        return $tag.($predicates !== [] ? '['.implode(' and ', $predicates).']' : '');
    }

    /**
     * XPath uchun xavfsiz matn literali (tirnoqlar muammosini hal qiladi).
     */
    protected function xpathLiteral(string $value): string
    {
        if (! str_contains($value, "'")) {
            return "'".$value."'";
        }

        if (! str_contains($value, '"')) {
            return '"'.$value.'"';
        }

        return "concat('".implode("', \"'\", '", explode("'", $value))."')";
    }

    /* ─────────────────────────────────────────────────────
     * Jadvalni to'rga yoyish (colspan / rowspan)
     * ───────────────────────────────────────────────────── */

    /**
     * Jadvalni to'liq to'rga yoyadi: birlashtirilgan katakchalar
     * o'z o'rnini egallagan holda nusxalanadi.
     *
     * @return array<int, array{cells: array<int, string>, is_header: bool}>
     */
    protected function buildGrid(DOMElement $table, DOMXPath $xpath): array
    {
        $rowNodes = $xpath->query('.//tr', $table);

        if ($rowNodes === false) {
            return [];
        }

        $grid = [];

        // col => ['text' => ..., 'remaining' => keyingi nechta qatorga cho'ziladi]
        $carry = [];

        foreach ($rowNodes as $tr) {
            // Katak ichidagi UYA jadvallarning qatorlarini chetlab o'tamiz
            if ($this->closestTable($tr) !== $table) {
                continue;
            }

            $cellNodes = $xpath->query('./th|./td', $tr);
            $cells = $cellNodes === false ? [] : iterator_to_array($cellNodes);

            if ($cells === [] && $carry === []) {
                continue;
            }

            $row = [];
            $col = 0;
            $index = 0;
            $total = count($cells);
            $guard = 0;
            $headerCells = 0;
            $placedCells = 0;

            while (($index < $total || isset($carry[$col])) && $guard++ < self::MAX_COLUMNS) {
                // Oldingi qatordan cho'zilib kelgan katak shu ustunni band qilgan
                if (isset($carry[$col])) {
                    $row[$col] = $carry[$col]['text'];

                    if (--$carry[$col]['remaining'] <= 0) {
                        unset($carry[$col]);
                    }

                    $col++;

                    continue;
                }

                $cell = $cells[$index++];

                if (! $cell instanceof DOMElement) {
                    continue;
                }

                $text = $this->cellText($cell);
                $colspan = max(1, (int) ($cell->getAttribute('colspan') ?: 1));
                $rowspan = max(1, (int) ($cell->getAttribute('rowspan') ?: 1));

                $placedCells++;

                if (strtolower($cell->nodeName) === 'th') {
                    $headerCells++;
                }

                for ($c = 0; $c < $colspan; $c++) {
                    // colspan yoyilayotganda yo'lda band ustun uchrasa — o'tkazamiz
                    while (isset($carry[$col]) && $guard++ < self::MAX_COLUMNS) {
                        $row[$col] = $carry[$col]['text'];

                        if (--$carry[$col]['remaining'] <= 0) {
                            unset($carry[$col]);
                        }

                        $col++;
                    }

                    $row[$col] = $text;

                    if ($rowspan > 1) {
                        $carry[$col] = ['text' => $text, 'remaining' => $rowspan - 1];
                    }

                    $col++;
                }
            }

            ksort($row);

            $grid[] = [
                'cells' => array_values($row),
                'is_header' => $placedCells > 0 && $headerCells === $placedCells,
            ];
        }

        return $grid;
    }

    /* ─────────────────────────────────────────────────────
     * To'rdan assotsiativ qatorlarga
     * ───────────────────────────────────────────────────── */

    /**
     * @return array<int, array<string, int|string>>
     */
    protected function rowsFrom(DOMElement $table, DOMXPath $xpath): array
    {
        $grid = $this->buildGrid($table, $xpath);

        if ($grid === []) {
            return [];
        }

        // Boshidagi ketma-ket sarlavha qatorlarini yig'amiz
        $headerRows = [];

        foreach ($grid as $i => $row) {
            if ($row['is_header']) {
                $headerRows[$i] = $row;

                continue;
            }

            if ($headerRows !== []) {
                break;
            }
        }

        $headers = $this->headerKeys($this->mergeHeaderRows($headerRows));
        $dataStart = $headerRows === [] ? 0 : max(array_keys($headerRows)) + 1;

        $rows = [];
        $columnCount = count($headers);

        for ($i = $dataStart, $n = count($grid); $i < $n; $i++) {
            $row = $grid[$i];

            // Jadval o'rtasidagi takroriy/guruh sarlavhalari
            if ($row['is_header']) {
                continue;
            }

            // "Guruh A" tipidagi bitta katakli ajratgich qatorlar
            if ($columnCount > 2 && count($row['cells']) === 1) {
                continue;
            }

            $assoc = [];

            foreach ($row['cells'] as $c => $value) {
                $key = $headers[$c] ?? 'col_'.$c;

                $assoc[$key] = in_array($key, self::NUMERIC_COLUMNS, true)
                    ? $this->toInt($value)
                    : $value;
            }

            if ($this->isBlankRow($assoc)) {
                continue;
            }

            $rows[] = $assoc;
        }

        return $rows;
    }

    /**
     * Ko'p qatorli sarlavhani bitta qatorga yig'adi.
     *
     * Wikipedia tez-tez ikki qavatli sarlavha ishlatadi:
     *
     *     | Pos | Team |    Matches    |   Goals    | Pts |
     *     |     |      | Pld| W | D | L| GF| GA| GD|     |
     *
     * Yuqorigi qator umumiy guruh nomini ("Matches"), pastki qator esa
     * HAQIQIY ustun nomlarini ("Pld", "W", ...) beradi. Shuning uchun har bir
     * ustun uchun ENG OXIRGI bo'sh bo'lmagan qiymatni olamiz — rowspan tufayli
     * "Pos"/"Team"/"Pts" pastki qatorga ham nusxalangani uchun ular yo'qolmaydi.
     *
     * @param  array<int, array{cells: array<int, string>, is_header: bool}>  $headerRows
     * @return array<int, string>
     */
    protected function mergeHeaderRows(array $headerRows): array
    {
        $merged = [];

        foreach ($headerRows as $row) {
            foreach ($row['cells'] as $column => $value) {
                if (trim($value) !== '') {
                    $merged[$column] = $value;
                }
            }
        }

        if ($merged === []) {
            return [];
        }

        // Bo'shliqlarni to'ldirib, uzluksiz indeksli massivga keltiramiz
        $cells = [];

        for ($c = 0, $n = max(array_keys($merged)) + 1; $c < $n; $c++) {
            $cells[$c] = $merged[$c] ?? '';
        }

        return $cells;
    }

    /**
     * Sarlavha katakchalarini yagona kalitlarga aylantiradi.
     * Takrorlanuvchi kalitlar _2, _3 ... bilan ajratiladi, shunda
     * hech qanday ustun yo'qolmaydi.
     *
     * @param  array<int, string>  $cells
     * @return array<int, string>
     */
    protected function headerKeys(array $cells): array
    {
        $keys = [];
        $seen = [];

        foreach ($cells as $i => $cell) {
            $key = $this->normalizeHeader($cell);

            if ($key === '') {
                $key = 'col_'.$i;
            }

            if (isset($seen[$key])) {
                $seen[$key]++;
                $key .= '_'.$seen[$key];
            } else {
                $seen[$key] = 1;
            }

            $keys[$i] = $key;
        }

        return $keys;
    }

    /**
     * Ustun sarlavhasini yagona kalitga keltirish.
     * Tanish bo'lmagan sarlavha slug sifatida saqlanadi — ma'lumot yo'qolmaydi.
     */
    protected function normalizeHeader(string $raw): string
    {
        $clean = $this->normalizeText($raw);

        if ($clean === '') {
            return '';
        }

        $key = mb_strtolower($clean, 'UTF-8');

        // Qavs ichidagi izoh: "Pts (ochko)" => "pts"
        $key = trim((string) preg_replace('/\s*\([^)]*\)/u', '', $key));

        // Nuqta/vergul kabi oxirgi belgilar: "Pld." => "pld"
        $key = trim($key, ' .:,;·-');

        if (isset(self::HEADER_MAP[$key])) {
            return self::HEADER_MAP[$key];
        }

        return $this->slug($clean);
    }

    /**
     * @param  array<string, int|string>  $row
     */
    protected function isBlankRow(array $row): bool
    {
        foreach ($row as $value) {
            if (is_int($value)) {
                continue;
            }

            if (trim($value) !== '') {
                return false;
            }
        }

        return true;
    }

    /* ─────────────────────────────────────────────────────
     * Matnni tozalash
     * ───────────────────────────────────────────────────── */

    /**
     * Katakcha matnini tozalab olish: <sup>[a]</sup> izohlari, tahrirlash
     * havolalari va saralash kalitlari olib tashlanadi, <br> bo'shliqqa
     * aylanadi (aks holda "Manchester<br>United" yopishib qoladi).
     */
    protected function cellText(DOMElement $cell): string
    {
        $clone = $cell->cloneNode(true);

        if (! $clone instanceof DOMElement) {
            return $this->normalizeText($cell->textContent);
        }

        $document = $clone->ownerDocument;

        foreach (self::JUNK_TAGS as $tag) {
            foreach (iterator_to_array($clone->getElementsByTagName($tag)) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        if ($document instanceof DOMDocument) {
            foreach (iterator_to_array($clone->getElementsByTagName('br')) as $br) {
                $br->parentNode?->replaceChild($document->createTextNode(' '), $br);
            }
        }

        foreach (iterator_to_array($clone->getElementsByTagName('*')) as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }

            $class = $element->getAttribute('class');

            if ($class === '') {
                continue;
            }

            foreach (self::JUNK_CLASSES as $junk) {
                if (str_contains($class, $junk)) {
                    $element->parentNode?->removeChild($element);

                    break;
                }
            }
        }

        return $this->normalizeText($clone->textContent);
    }

    /**
     * Ko'rinmas bo'shliqlar, izoh belgilari va apostrof variantlarini normallashtirish.
     */
    protected function normalizeText(string $text): string
    {
        $text = str_replace(
            [
                "\u{00A0}", "\u{202F}", "\u{2009}", "\u{2007}",  // har xil bo'shliqlar
                "\u{200B}", "\u{200E}", "\u{200F}", "\u{FEFF}", "\u{00AD}", // ko'rinmas belgilar
                "\u{02BB}", "\u{02BC}", "\u{2018}", "\u{2019}", '`', "\u{00B4}", // apostroflar
            ],
            [
                ' ', ' ', ' ', ' ',
                '', '', '', '', '',
                "'", "'", "'", "'", "'", "'",
            ],
            $text,
        );

        // Izoh belgilari: [a], [1], [note 2], [eslatma]
        $text = (string) preg_replace('/\[[^\]]{0,12}\]/u', '', $text);

        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    protected function slug(string $text): string
    {
        $slug = (string) preg_replace(
            '/[^\p{L}\p{N}]+/u',
            '_',
            mb_strtolower($text, 'UTF-8'),
        );

        $slug = trim($slug, '_');

        return $slug !== '' ? $slug : 'column';
    }
}
