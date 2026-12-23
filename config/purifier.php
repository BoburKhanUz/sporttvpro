<?php

/**
 * Ok, glad you are here
 * first we get a config instance, and set the settings
 * $config = HTMLPurifier_Config::createDefault();
 * $config->set('Core.Encoding', $this->config->get('purifier.encoding'));
 * $config->set('Cache.SerializerPath', $this->config->get('purifier.cachePath'));
 * if ( ! $this->config->get('purifier.finalize')) {
 *     $config->autoFinalize = false;
 * }
 * $config->loadArray($this->getConfig());
 *
 * You must NOT delete the default settings
 * anything in settings should be compacted with params that needed to instance HTMLPurifier_Config.
 *
 * @link http://htmlpurifier.org/live/configdoc/plain.html
 */

return [
    'encoding' => 'UTF-8',
    'finalize' => true,
    'ignoreNonStrings' => false,
    'cachePath' => storage_path('app/purifier'),
    'cacheFileMode' => 0755,
    'settings' => [
        'default' => [
            'HTML.Doctype' => 'HTML 4.01 Transitional',
            'HTML.Allowed' => 'div,b,strong,i,em,u,a[href|title],ul,ol,li,p[style],br,span[style],img[width|height|alt|src]',
            'CSS.AllowedProperties' => 'font,font-size,font-weight,font-style,font-family,text-decoration,padding-left,color,background-color,text-align',
            'AutoFormat.AutoParagraph' => true,
            'AutoFormat.RemoveEmpty' => true,
        ],

        /*
        |----------------------------------------------------------------------
        | news — maqola matni (news_translations.content)
        |----------------------------------------------------------------------
        |
        | NEGA ALOHIDA PROFIL: sukut `default` maqola uchun juda tor —
        | sarlavha (h2/h3), jadval, iqtibos va `<pre>` yo'q, ya'ni admin
        | yozgan oddiy maqola ham buzilardi.
        |
        | NEGA UMUMAN KERAK: `news_translations.content` shablonda
        | `{!! !!}` bilan XOM chiqadi (news/show.blade.php) va unga UCH yo'ldan
        | ma'lumot kiradi: admin paneli, Claude tarjimasi va tashqi n8n API.
        | Ilgari faqat admin yo'li `strip_tags($html, $allowed)` bilan
        | tozalanardi — u esa TEGLARNI filtrlaydi, ATRIBUTLARNI emas. Ya'ni
        | `<a onclick="...">` yoki `<img onerror="...">` bemalol o'tib ketardi.
        | Qolgan ikki yo'l umuman tozalanmasdi.
        |
        | HTMLPurifier teglarni ham, atributlarni ham oq ro'yxat bo'yicha
        | qayta quradi: ro'yxatda yo'q narsa saqlanmaydi, ya'ni `onclick`,
        | `onerror`, `javascript:` va `<script>` o'tolmaydi.
        |
        | Tozalash MODEL qatlamida (NewsTranslation::setContentAttribute)
        | qo'llanadi — shunda uchala yo'l ham, kelajakdagi yangilari ham
        | avtomatik qoplanadi.
        */
        'news' => [
            'HTML.Doctype' => 'HTML 4.01 Transitional',

            // Atributlar ATAYLAB sanab o'tilgan. `a` da `target` yo'q —
            // `rel="noopener"` siz `target="_blank"` tabnabbing beradi;
            // kerak bo'lsa ikkalasi birga qo'shilsin.
            'HTML.Allowed' => 'p,br,b,strong,i,em,u,s,'
                .'ul,ol,li,'
                .'h2,h3,h4,'
                .'blockquote,pre,code,'
                .'a[href|title|rel],'
                .'img[src|alt|width|height],'
                .'figure,figcaption,'
                .'table,thead,tbody,tr,th,td',

            // Inline style UMUMAN yo'q: `style` orqali sahifani qoplab
            // oladigan element yasash yoki boshqa kontentni yashirish mumkin.
            'CSS.AllowedProperties' => '',

            // Faqat shu sxemalar. `javascript:` va `data:` ro'yxatda YO'Q.
            'URI.AllowedSchemes' => ['http' => true, 'https' => true, 'mailto' => true],

            // AutoParagraph O'CHIQ: Claude tayyor <p> beradi, yoqilsa
            // matn ikki marta o'raladi va bo'sh paragraflar paydo bo'ladi.
            'AutoFormat.AutoParagraph' => false,
            'AutoFormat.RemoveEmpty' => true,

            // Tashqi havolalarga rel qo'shamiz — SEO va tabnabbing himoyasi.
            'HTML.TargetBlank' => false,
            'HTML.Nofollow' => true,
        ],
        'test' => [
            'Attr.EnableID' => 'true',
        ],
        'youtube' => [
            'HTML.SafeIframe' => 'true',
            'URI.SafeIframeRegexp' => '%^(http://|https://|//)(www.youtube.com/embed/|player.vimeo.com/video/)%',
        ],
        'custom_definition' => [
            'id' => 'html5-definitions',
            'rev' => 1,
            'debug' => false,
            'elements' => [
                // http://developers.whatwg.org/sections.html
                ['section', 'Block', 'Flow', 'Common'],
                ['nav',     'Block', 'Flow', 'Common'],
                ['article', 'Block', 'Flow', 'Common'],
                ['aside',   'Block', 'Flow', 'Common'],
                ['header',  'Block', 'Flow', 'Common'],
                ['footer',  'Block', 'Flow', 'Common'],

                // Content model actually excludes several tags, not modelled here
                ['address', 'Block', 'Flow', 'Common'],
                ['hgroup', 'Block', 'Required: h1 | h2 | h3 | h4 | h5 | h6', 'Common'],

                // http://developers.whatwg.org/grouping-content.html
                ['figure', 'Block', 'Optional: (figcaption, Flow) | (Flow, figcaption) | Flow', 'Common'],
                ['figcaption', 'Inline', 'Flow', 'Common'],

                // http://developers.whatwg.org/the-video-element.html#the-video-element
                ['video', 'Block', 'Optional: (source, Flow) | (Flow, source) | Flow', 'Common', [
                    'src' => 'URI',
                    'type' => 'Text',
                    'width' => 'Length',
                    'height' => 'Length',
                    'poster' => 'URI',
                    'preload' => 'Enum#auto,metadata,none',
                    'controls' => 'Bool',
                ]],
                ['source', 'Block', 'Flow', 'Common', [
                    'src' => 'URI',
                    'type' => 'Text',
                ]],

                // http://developers.whatwg.org/text-level-semantics.html
                ['s',    'Inline', 'Inline', 'Common'],
                ['var',  'Inline', 'Inline', 'Common'],
                ['sub',  'Inline', 'Inline', 'Common'],
                ['sup',  'Inline', 'Inline', 'Common'],
                ['mark', 'Inline', 'Inline', 'Common'],
                ['wbr',  'Inline', 'Empty', 'Core'],

                // http://developers.whatwg.org/edits.html
                ['ins', 'Block', 'Flow', 'Common', ['cite' => 'URI', 'datetime' => 'CDATA']],
                ['del', 'Block', 'Flow', 'Common', ['cite' => 'URI', 'datetime' => 'CDATA']],
            ],
            'attributes' => [
                ['iframe', 'allowfullscreen', 'Bool'],
                ['table', 'height', 'Text'],
                ['td', 'border', 'Text'],
                ['th', 'border', 'Text'],
                ['tr', 'width', 'Text'],
                ['tr', 'height', 'Text'],
                ['tr', 'border', 'Text'],
            ],
        ],
        'custom_attributes' => [
            ['a', 'target', 'Enum#_blank,_self,_target,_top'],
        ],
        'custom_elements' => [
            ['u', 'Inline', 'Inline', 'Common'],
        ],
    ],

];
