<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Email' ) ) {
    final class WordPlus_SDK_Email
    {
        const LETTER = 1;

        private $letter = false;

        const FONT = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";

        const LIGHT = array(
            'page'   => '#f4f4f5',
            'card'   => '#ffffff',
            'text'   => '#18181b',
            'accent' => '#2563eb',
        );

        const DARK = array(
            'page'   => '#0f0f11',
            'card'   => '#1c1c1f',
            'text'   => '#f4f4f5',
            'border' => '#2e2e33',
            'bubble' => '#2a2a2f',
            'muted'  => '#a1a1aa',
        );

        const INITIALS = array(
            array( '#ede9fe', '#5b21b6' ),
            array( '#dbeafe', '#1e40af' ),
            array( '#dcfce7', '#166534' ),
            array( '#fef3c7', '#92400e' ),
            array( '#fce7f3', '#9d174d' ),
            array( '#ccfbf1', '#115e59' ),
        );

        public function render( array $email )
        {
            $this->letter = ! empty( $email['letter'] );

            $given = isset( $email['colors'] ) && is_array( $email['colors'] ) ? $email['colors'] : array();
            if ( $this->letter ) {
                $given['page'] = isset( $given['card'] ) ? $given['card'] : self::LIGHT['card'];
                unset( $email['brand'] );
            }
            $colors = $this->colors( $given );
            $rtl    = isset( $email['rtl'] ) ? (bool) $email['rtl'] : is_rtl();
            $dark   = ! empty( $email['dark'] );
            $start  = $rtl ? 'right' : 'left';
            $title  = isset( $email['title'] ) ? (string) $email['title'] : '';
            $text   = array();

            $brand = $this->brand( isset( $email['brand'] ) && is_array( $email['brand'] ) ? $email['brand'] : array(), $colors, $text, $rtl );
            $card  = $this->intro( $email, $colors, $text ) . $this->blocks( isset( $email['blocks'] ) && is_array( $email['blocks'] ) ? $email['blocks'] : array(), $colors, $rtl, $text );

            if ( ! empty( $email['button']['label'] ) && ! empty( $email['button']['url'] ) ) {
                $card  .= $this->button( (string) $email['button']['label'], (string) $email['button']['url'], $colors );
                $text[] = $email['button']['label'] . ': ' . $email['button']['url'];
            }

            $footer = $this->footer( isset( $email['footer'] ) && is_array( $email['footer'] ) ? $email['footer'] : array(), $colors, $text );

            if ( $this->letter ) {
                $card  .= '' === $footer ? '' : '<div class="wplus-email-footer" style="margin:16px 0 0;font-size:12px;line-height:18px;color:' . $colors['footer'] . ';">' . $footer . '</div>';
                $footer = '';
            } elseif ( ! empty( $email['inside'] ) ) {
                $rule   = '<div class="wplus-email-rule" style="height:0;line-height:0;font-size:0;border-top:1px solid ' . $colors['rule'] . ';">&nbsp;</div>';
                $card   = ( '' === $brand ? '' : '<div style="margin:0 0 14px;">' . $brand . '</div>' . $rule . '<div style="height:20px;line-height:20px;font-size:0;">&nbsp;</div>' )
                    . $card
                    . ( '' === $footer ? '' : '<div style="height:20px;line-height:20px;font-size:0;">&nbsp;</div>' . $rule . '<div class="wplus-email-footer" style="padding:14px 0 0;font-size:12.5px;line-height:19px;color:' . $colors['footer'] . ';">' . $footer . '</div>' );
                $brand  = '';
                $footer = '';
            }

            $preheader = isset( $email['preheader'] ) ? trim( (string) $email['preheader'] ) : '';
            $hidden    = '' === $preheader ? '' : '<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">' . esc_html( $preheader ) . str_repeat( '&#847;&zwnj;&nbsp;', 40 ) . '</div>';
            $schemes   = $dark || $this->letter ? 'light dark' : 'light';
            $ground    = function ( $color, $attribute = false ) {
                if ( $this->letter ) {
                    return '';
                }

                return $attribute ? ' bgcolor="' . $color . '"' : 'background:' . $color . ';';
            };

            $html = '<!DOCTYPE html>'
                . '<html lang="' . esc_attr( str_replace( '_', '-', determine_locale() ) ) . '" dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">'
                . '<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="x-apple-disable-message-reformatting">'
                . '<meta name="color-scheme" content="' . $schemes . '"><meta name="supported-color-schemes" content="' . $schemes . '">'
                . '<title>' . esc_html( $title ) . '</title>'
                . '<style>' . $this->styles( $dark ) . ( $dark && ! empty( $email['inside'] ) ? '@media (prefers-color-scheme:dark){.wplus-email-rule{border-top-color:' . self::DARK['border'] . ' !important;}}' : '' ) . $this->line_styles( $dark, $card ) . '</style>'
                . '<!--[if mso]><style>table,td,div,a,span{font-family:Arial,sans-serif !important;}</style><![endif]-->'
                . '</head>'
                . '<body class="wplus-email-page" style="' . ( $this->letter ? '' : 'margin:0;padding:0;' ) . 'width:100%;' . $ground( $colors['page'] ) . '-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">'
                . $hidden
                . '<table role="presentation" class="wplus-email-page" width="100%" cellpadding="0" cellspacing="0" border="0"' . $ground( $colors['page'], true ) . ' style="width:100%;' . $ground( $colors['page'] ) . '">'
                . '<tr><td align="' . ( $this->letter ? $start : 'center' ) . '" class="wplus-email-outer" style="padding:' . ( $this->letter ? '0' : '32px 16px' ) . ';">'
                . ( $this->letter ? '' : '<!--[if mso]><table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->' )
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;' . ( $this->letter ? '' : 'max-width:560px;' ) . '">'
                . ( '' === $brand ? '' : '<tr><td style="padding:0 4px 16px;text-align:' . $start . ';">' . $brand . '</td></tr>' )
                . '<tr><td class="wplus-email-card wplus-email-text"' . $ground( $colors['card'], true ) . ' style="' . $ground( $colors['card'] ) . ( $this->letter ? 'padding:0;' : 'border:1px solid ' . $colors['border'] . ';border-radius:16px;padding:32px;' ) . 'text-align:' . $start . ';font-family:' . self::FONT . ';font-size:15px;line-height:24px;' . $this->ink( $colors ) . '">'
                . $card
                . '</td></tr>'
                . ( '' === $footer ? '' : '<tr><td class="wplus-email-footer" style="padding:20px 16px 0;text-align:center;font-family:' . self::FONT . ';font-size:12px;line-height:18px;color:' . $colors['footer'] . ';">' . $footer . '</td></tr>' )
                . '</table>'
                . ( $this->letter ? '' : '<!--[if mso]></td></tr></table><![endif]-->' )
                . '</td></tr></table>'
                . '</body></html>';

            return array(
                'html' => $html,
                'text' => implode( "\n\n", array_filter( $text, 'strlen' ) ) . "\n",
            );
        }

        public function blocks_html( array $blocks, array $colors = array(), $rtl = null )
        {
            $text         = array();
            $this->letter = false;

            return $this->blocks( $blocks, $this->colors( $colors ), null === $rtl ? is_rtl() : (bool) $rtl, $text );
        }

        public function initials( $name )
        {
            $words = preg_split( '/[\s\-_.]+/u', trim( wp_strip_all_tags( (string) $name ) ), -1, PREG_SPLIT_NO_EMPTY );

            if ( empty( $words ) ) {
                return '?';
            }

            $first = $this->first_letter( $words[0] );

            if ( count( $words ) > 1 ) {
                $first .= $this->first_letter( $words[ count( $words ) - 1 ] );
            }

            return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first, 'UTF-8' ) : strtoupper( $first );
        }

        private function first_letter( $word )
        {
            return function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1, 'UTF-8' ) : substr( $word, 0, 1 );
        }

        private function brand( array $brand, array $colors, array &$text, $rtl = false )
        {
            $name = isset( $brand['name'] ) ? trim( (string) $brand['name'] ) : '';
            $url  = isset( $brand['url'] ) ? (string) $brand['url'] : '';
            $logo = isset( $brand['logo'] ) ? (string) $brand['logo'] : '';

            if ( '' === $name && '' === $logo ) {
                return '';
            }

            $tag = isset( $brand['tag'] ) ? trim( (string) $brand['tag'] ) : '';

            if ( '' !== $name ) {
                $text[] = $name . ( '' === $tag ? '' : ' · ' . $tag );
            }

            if ( '' !== $logo ) {
                $width = isset( $brand['logo_width'] ) ? min( 552, max( 0, (int) $brand['logo_width'] ) ) : 0;
                $inner = '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '"' . ( $width > 0 ? ' width="' . $width . '"' : '' ) . ' style="display:block;' . ( $width > 0 ? 'width:' . $width . 'px;' : '' ) . 'max-width:100%;height:auto;border:0;outline:none;text-decoration:none;">';
            } else {
                $inner = '<span class="wplus-email-brand" style="font-family:' . self::FONT . ';font-size:17px;line-height:24px;font-weight:700;' . $this->ink( $colors ) . '">' . esc_html( $name ) . '</span>';
            }

            $middle = '' !== $logo && '' !== $tag ? 'vertical-align:middle;' : '';

            if ( '' === $url ) {
                $linked = '' === $middle ? $inner : '<span style="display:inline-block;' . $middle . '">' . $inner . '</span>';
            } else {
                $linked = '<a href="' . esc_url( $url ) . '" style="text-decoration:none;' . $this->ink( $colors ) . 'display:inline-block;' . $middle . '">' . $inner . '</a>';
            }

            if ( '' === $tag ) {
                return $linked;
            }

            return $linked . '<span class="wplus-email-muted" style="font-family:' . self::FONT . ';font-size:13px;line-height:24px;font-weight:400;color:' . $colors['muted'] . ';margin-' . ( $rtl ? 'right' : 'left' ) . ':8px;' . $middle . '">' . esc_html( $tag ) . '</span>';
        }

        private function intro( array $email, array $colors, array &$text )
        {
            $html = '';

            if ( ! empty( $email['greeting'] ) ) {
                $html  .= '<div class="wplus-email-muted" style="margin:0 0 6px;font-size:15px;line-height:22px;color:' . $colors['muted'] . ';">' . esc_html( $email['greeting'] ) . '</div>';
                $text[] = (string) $email['greeting'];
            }

            $heading    = isset( $email['heading'] ) ? (string) $email['heading'] : '';
            $subheading = isset( $email['subheading'] ) ? (string) $email['subheading'] : '';

            if ( '' !== $heading ) {
                $html .= '<h1 class="wplus-email-text" style="margin:0 0 ' . ( '' === $subheading ? '24px' : '6px' ) . ';font-family:' . self::FONT . ';font-size:22px;line-height:30px;font-weight:600;' . $this->ink( $colors ) . '">' . esc_html( $heading ) . '</h1>';
            }

            if ( '' !== $subheading ) {
                $html .= '<div class="wplus-email-muted" style="margin:0 0 24px;font-size:14px;line-height:20px;color:' . $colors['muted'] . ';">' . esc_html( $subheading ) . '</div>';
            }

            if ( '' !== $heading || '' !== $subheading ) {
                $text[] = trim( $heading . "\n" . $subheading );
            }

            return $html;
        }

        private function blocks( array $blocks, array $colors, $rtl, array &$text )
        {
            $html = '';

            foreach ( $blocks as $block ) {
                $type = isset( $block['type'] ) ? $block['type'] : '';

                switch ( $type ) {
                    case 'message':
                        $html .= $this->message( $block, $colors, $rtl, $text );
                        break;

                    case 'faces':
                        $html .= $this->faces( $block, $rtl );
                        break;

                    case 'stats':
                        $html .= $this->stats( $block, $colors, $rtl, $text );
                        break;

                    case 'system':
                        $line   = isset( $block['text'] ) ? (string) $block['text'] : '';
                        $html  .= '<div class="wplus-email-muted" style="margin:0 0 20px;text-align:center;font-size:13px;line-height:18px;color:' . $colors['muted'] . ';">' . $this->lines( $line ) . '</div>';
                        $text[] = '— ' . $line . ' —';
                        break;

                    case 'text':
                        $line   = isset( $block['text'] ) ? (string) $block['text'] : '';
                        $html  .= '<div class="wplus-email-text" style="margin:0 0 ' . ( $this->letter ? '16px' : '24px' ) . ';font-size:15px;line-height:24px;' . $this->ink( $colors ) . '">' . $this->lines( $line ) . '</div>';
                        $text[] = $line;
                        break;

                    case 'signature':
                        $html .= $this->signature( $block, $colors, $text );
                        break;

                    case 'files':
                        $html .= $this->files( $block, $colors, $text );
                        break;

                    case 'choices':
                        $html .= $this->choices( $block, $colors, $rtl, $text );
                        break;

                    case 'html':
                        $markup = isset( $block['html'] ) ? wp_kses_post( (string) $block['html'] ) : '';
                        $html  .= '<div style="margin:0 0 24px;">' . $markup . '</div>';
                        $text[] = $this->plain( $markup );
                        break;

                    case 'quote':
                        $html .= $this->quote( $block, $colors, $rtl, $text );
                        break;

                    case 'sent':
                        $html .= $this->sent( $block, $colors, $rtl, $text );
                        break;

                    case 'note':
                        $line   = isset( $block['text'] ) ? (string) $block['text'] : '';
                        $html  .= '<div class="wplus-email-muted" style="margin:0 0 24px;font-size:13.5px;line-height:21px;color:' . $colors['muted'] . ';">' . $this->lines( $line ) . '</div>';
                        $text[] = $line;
                        break;

                    case 'fields':
                        $html .= $this->fields( $block, $colors, $rtl, $text );
                        break;

                    case 'badges':
                        $html .= $this->badges( $block, $colors, $rtl, $text );
                        break;

                    case 'buttons':
                        $html .= $this->buttons( $block, $colors, $rtl, $text );
                        break;

                    case 'quiet':
                        $html .= $this->quiet( $block, $colors, $text );
                        break;

                    case 'source':
                        $html .= $this->source( $block, $colors, $rtl, $text );
                        break;
                }
            }

            return $html;
        }

        private function label( array $block, array $colors, array &$text )
        {
            $label = isset( $block['label'] ) ? trim( (string) $block['label'] ) : '';

            if ( '' === $label ) {
                return '';
            }

            $text[] = $label;

            return '<div class="wplus-email-muted" style="margin:0 0 8px;font-size:13px;line-height:18px;color:' . $colors['muted'] . ';">' . esc_html( $label ) . '</div>';
        }

        private function quote( array $block, array $colors, $rtl, array &$text )
        {
            $words = isset( $block['text'] ) ? (string) $block['text'] : '';
            $html  = $this->label( $block, $colors, $text );

            $text[] = $this->quoted( $words );

            return $html . '<div class="wplus-email-bubble' . ( $this->letter ? '' : ' wplus-email-edge' ) . '" style="margin:0 0 24px;padding:10px 14px;background:' . $colors['bubble'] . ';border-' . ( $rtl ? 'right' : 'left' ) . ':3px solid ' . $colors['edge'] . ';border-radius:4px;font-size:15px;line-height:22px;color:' . $colors['text'] . ';word-break:break-word;overflow-wrap:anywhere;">' . $this->lines( $words ) . '</div>';
        }

        private function sent( array $block, array $colors, $rtl, array &$text )
        {
            $words = isset( $block['text'] ) ? (string) $block['text'] : '';
            $label = isset( $block['label'] ) ? trim( (string) $block['label'] ) : '';
            $start = $rtl ? 'right' : 'left';

            $text[] = ( '' === $label ? '' : $label . "\n" ) . $this->quoted( $words );

            return ( '' === $label ? '' : '<div class="wplus-email-muted" style="margin:0 0 ' . ( $this->letter ? '4px' : '12px' ) . ';font-size:13px;line-height:18px;color:' . $colors['muted'] . ';">' . esc_html( $label ) . '</div>' )
                . '<div class="wplus-email-muted wplus-email-line" style="margin:0 0 ' . ( $this->letter ? '16px' : '24px' ) . ';padding:2px 0;padding-' . $start . ':14px;border-' . $start . ':3px solid ' . $colors['border'] . ';font-size:14px;line-height:21px;color:' . $colors['muted'] . ';word-break:break-word;overflow-wrap:anywhere;">' . $this->lines( $words ) . '</div>';
        }

        private function fields( array $block, array $colors, $rtl, array &$text )
        {
            $rows  = isset( $block['rows'] ) && is_array( $block['rows'] ) ? array_values( array_filter( $block['rows'], 'is_array' ) ) : array();
            $start = $rtl ? 'right' : 'left';

            if ( empty( $rows ) ) {
                return '';
            }

            $html  = $this->label( $block, $colors, $text );
            $cells = '';
            $lines = array();

            foreach ( $rows as $index => $row ) {
                $label   = isset( $row['label'] ) ? (string) $row['label'] : '';
                $value   = isset( $row['value'] ) ? (string) $row['value'] : '';
                $border  = 0 === $index ? '' : 'border-top:1px solid ' . $colors['rule'] . ';';
                $line    = 0 === $index ? '' : ' wplus-email-line';
                $cells  .= '<tr><td valign="top" class="wplus-email-muted' . $line . '" style="width:150px;padding:9px 14px;font-size:14px;line-height:20px;color:' . $colors['muted'] . ';text-align:' . $start . ';vertical-align:top;' . $border . '">' . esc_html( $label ) . '</td>'
                    . '<td valign="top" class="wplus-email-text' . $line . '" style="padding:9px 14px;font-size:14px;line-height:20px;' . $this->ink( $colors ) . 'text-align:' . $start . ';vertical-align:top;word-break:break-word;overflow-wrap:anywhere;' . $border . '">' . $this->lines( $value ) . '</td></tr>';
                $lines[] = $label . ': ' . $value;
            }

            if ( ! empty( $block['quoted'] ) ) {
                $text[] = $this->quoted( implode( "\n", $lines ) );
                $cells  = str_replace( 'border-top:1px solid ' . $colors['rule'] . ';', '', str_replace( 'padding:9px 14px;', 'padding:3px 14px 3px 0;', $cells ) );

                return $html . '<table role="presentation" class="wplus-email-line" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:0 0 ' . ( $this->letter ? '16px' : '24px' ) . ';border-' . $start . ':3px solid ' . $colors['border'] . ';">'
                    . '<tr><td style="padding-' . $start . ':14px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;">' . $cells . '</table></td></tr></table>';
            }

            $text[] = implode( "\n", $lines );

            return $html . '<table role="presentation" class="wplus-email-line" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:0 0 24px;border:1px solid ' . $colors['border'] . ';border-radius:8px;border-collapse:separate;">' . $cells . '</table>';
        }

        private function badges( array $block, array $colors, $rtl, array &$text )
        {
            $pills = '';
            $words = array();
            $end   = $rtl ? 'left' : 'right';

            foreach ( isset( $block['items'] ) && is_array( $block['items'] ) ? $block['items'] : array() as $item ) {
                $said = isset( $item['text'] ) ? trim( (string) $item['text'] ) : '';

                if ( '' === $said ) {
                    continue;
                }

                $tone   = isset( $item['tone'] ) && 'high' === $item['tone'] ? 'color:#7a3d00;background:#fff1e0;' : 'color:' . $colors['muted'] . ';background:' . $colors['bubble'] . ';';
                $pills .= '<span style="display:inline-block;margin:0 0 6px;margin-' . $end . ':6px;padding:1px 9px;font-size:12px;font-weight:600;line-height:20px;border-radius:999px;' . $tone . '">' . esc_html( $said ) . '</span>';
                $words[] = $said;
            }

            if ( '' === $pills ) {
                return '';
            }

            $text[] = implode( ' · ', $words );

            return '<div style="margin:0 0 14px;">' . $pills . '</div>';
        }

        private function buttons( array $block, array $colors, $rtl, array &$text )
        {
            $own   = isset( $block['color'] ) ? $this->hex( $block['color'] ) : '';
            $tint  = '' === $own ? $colors : array_merge( $colors, array( 'accent' => $own, 'on_accent' => $this->contrast( $own, '#ffffff' ) >= $this->contrast( $own, '#18181b' ) ? '#ffffff' : '#18181b' ) );
            $cells = '';
            $end   = $rtl ? 'left' : 'right';

            foreach ( isset( $block['items'] ) && is_array( $block['items'] ) ? $block['items'] : array() as $item ) {
                if ( empty( $item['label'] ) || empty( $item['url'] ) ) {
                    continue;
                }

                $cells .= '<td style="padding-' . $end . ':8px;">'
                    . '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="' . $tint['accent'] . '" style="background:' . $tint['accent'] . ';border-radius:10px;text-align:center;">'
                    . '<a href="' . esc_url( (string) $item['url'] ) . '" target="_blank" style="display:inline-block;padding:12px 20px;border:1px solid ' . $tint['accent'] . ';border-radius:10px;font-family:' . self::FONT . ';font-size:15px;line-height:20px;font-weight:600;color:' . $tint['on_accent'] . ';text-decoration:none;">' . esc_html( (string) $item['label'] ) . '</a>'
                    . '</td></tr></table></td>';
                $text[] = $item['label'] . ': ' . $item['url'];
            }

            if ( '' === $cells ) {
                return '';
            }

            return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;"><tr>' . $cells . '</tr></table>';
        }

        private function quiet( array $block, array $colors, array &$text )
        {
            $words = isset( $block['text'] ) ? (string) $block['text'] : '';
            $label = isset( $block['label'] ) ? (string) $block['label'] : '';
            $url   = isset( $block['url'] ) ? (string) $block['url'] : '';
            $link  = '' === $label || '' === $url ? esc_html( $label ) : '<a href="' . esc_url( $url ) . '" style="color:' . $colors['accent'] . ';">' . esc_html( $label ) . '</a>';

            $text[] = str_replace( '{link}', '' === $url ? $label : $label . ' (' . $url . ')', $words );

            return '<div class="wplus-email-muted' . ( $this->letter ? '' : ' wplus-email-line' ) . '" style="' . ( $this->letter ? 'margin:0 0 16px;' : 'margin:0 0 20px;padding:12px 0 0;border-top:1px solid ' . $colors['rule'] . ';' ) . 'font-size:13px;line-height:19px;color:' . $colors['muted'] . ';">' . str_replace( '{link}', $link, esc_html( $words ) ) . '</div>';
        }

        private function signature( array $block, array $colors, array &$text )
        {
            $lines = array_values( array_filter( array_map( 'trim', array_map( 'strval', isset( $block['lines'] ) && is_array( $block['lines'] ) ? $block['lines'] : array() ) ), 'strlen' ) );

            if ( empty( $lines ) ) {
                return '';
            }

            $text[] = implode( "\n", $lines );
            $html   = '<div class="wplus-email-text" style="' . $this->ink( $colors ) . '">' . esc_html( array_shift( $lines ) ) . '</div>';

            foreach ( $lines as $line ) {
                $html .= '<div class="wplus-email-muted" style="color:' . $colors['muted'] . ';">' . esc_html( $line ) . '</div>';
            }

            return '<div style="margin:0 0 ' . ( $this->letter ? '16px' : '24px' ) . ';font-size:15px;line-height:22px;">' . $html . '</div>';
        }

        private function files( array $block, array $colors, array &$text )
        {
            $rows  = '';
            $plain = array();

            foreach ( isset( $block['items'] ) && is_array( $block['items'] ) ? $block['items'] : array() as $file ) {
                if ( empty( $file['name'] ) || empty( $file['url'] ) ) {
                    continue;
                }

                $size    = isset( $file['size'] ) ? trim( (string) $file['size'] ) : '';
                $rows   .= '<div style="margin:0 0 4px;"><a href="' . esc_url( (string) $file['url'] ) . '" style="color:' . $colors['accent'] . ';">' . esc_html( (string) $file['name'] ) . '</a>'
                    . ( '' === $size ? '' : '<span class="wplus-email-muted" style="color:' . $colors['muted'] . ';"> &nbsp;' . esc_html( $size ) . '</span>' ) . '</div>';
                $plain[] = $file['name'] . ': ' . $file['url'];
            }

            if ( '' === $rows ) {
                return '';
            }

            $text[] = implode( "\n", $plain );

            return '<div style="margin:0 0 16px;font-size:14px;line-height:20px;word-break:break-word;overflow-wrap:anywhere;">' . $rows . '</div>';
        }

        private function choices( array $block, array $colors, $rtl, array &$text )
        {
            $own   = isset( $block['color'] ) ? $this->hex( $block['color'] ) : '';
            $tint  = '' === $own ? $colors['accent'] : $own;
            $label = isset( $block['label'] ) ? trim( (string) $block['label'] ) : '';
            $end   = $rtl ? 'left' : 'right';
            $pills = '';
            $plain = array();

            foreach ( isset( $block['items'] ) && is_array( $block['items'] ) ? $block['items'] : array() as $item ) {
                if ( empty( $item['label'] ) || empty( $item['url'] ) ) {
                    continue;
                }

                $pills  .= '<a href="' . esc_url( (string) $item['url'] ) . '" target="_blank" style="display:inline-block;margin:8px 0 0;margin-' . $end . ':8px;padding:5px 14px;border:1px solid ' . $tint . ';border-radius:999px;font-size:14px;line-height:20px;font-weight:600;color:' . $tint . ';text-decoration:none;">' . esc_html( (string) $item['label'] ) . '</a>';
                $plain[] = $item['label'] . ': ' . $item['url'];
            }

            if ( '' === $pills ) {
                return '';
            }

            $text[] = ( '' === $label ? '' : $label . "\n" ) . implode( "\n", $plain );

            return '<div style="margin:0 0 20px;font-size:15px;line-height:22px;">'
                . ( '' === $label ? '' : '<div class="wplus-email-text" style="' . $this->ink( $colors ) . '">' . esc_html( $label ) . '</div>' )
                . $pills . '</div>';
        }

        private function source( array $block, array $colors, $rtl, array &$text )
        {
            $words = isset( $block['text'] ) ? trim( (string) $block['text'] ) : '';
            $mark  = isset( $block['mark'] ) ? trim( wp_strip_all_tags( (string) $block['mark'] ) ) : '';
            $mark  = function_exists( 'mb_substr' ) ? mb_substr( $mark, 0, 3, 'UTF-8' ) : substr( $mark, 0, 3 );
            $tint  = isset( $block['color'] ) ? $this->hex( $block['color'] ) : '';
            $tint  = '' === $tint ? $colors['accent'] : $tint;
            $ink   = $this->contrast( $tint, '#ffffff' ) >= $this->contrast( $tint, '#18181b' ) ? '#ffffff' : '#18181b';

            if ( '' === $words && '' === $mark ) {
                return '';
            }

            $text[] = $words;

            $square = '' === $mark ? '' : '<span style="display:inline-block;min-width:18px;height:18px;padding:0 3px;margin-' . ( $rtl ? 'left' : 'right' ) . ':6px;border-radius:4px;background:' . $tint . ';color:' . $ink . ';font-size:9px;font-weight:700;line-height:18px;text-align:center;vertical-align:1px;">' . esc_html( $mark ) . '</span>';

            return '<div class="wplus-email-muted" style="margin:0 0 12px;font-size:13px;line-height:18px;color:' . $colors['muted'] . ';">' . $square . esc_html( $words ) . '</div>';
        }

        private function quoted( $words )
        {
            return implode( "\n", array_map( function ( $line ) {
                return '> ' . $line;
            }, explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", (string) $words ) ) ) );
        }

        private function message( array $block, array $colors, $rtl, array &$text )
        {
            $name   = isset( $block['name'] ) ? (string) $block['name'] : '';
            $time   = isset( $block['time'] ) ? (string) $block['time'] : '';
            $lines  = isset( $block['lines'] ) && is_array( $block['lines'] ) ? $block['lines'] : array();
            $avatar = isset( $block['avatar'] ) ? (string) $block['avatar'] : '';
            $end    = $rtl ? 'left' : 'right';
            $corner = $rtl ? '18px 4px 18px 18px' : '4px 18px 18px 18px';
            $face   = $this->face( $name, $avatar, isset( $block['initials'] ) ? (string) $block['initials'] : '', isset( $block['tint'] ) && is_array( $block['tint'] ) ? $block['tint'] : array() );

            $bubbles = '';

            foreach ( $lines as $line ) {
                $bubbles .= '<div style="margin:0 0 4px;"><div class="wplus-email-bubble" style="display:inline-block;max-width:100%;background:' . $colors['bubble'] . ';border-radius:' . $corner . ';padding:10px 14px;font-size:15px;line-height:22px;color:' . $colors['text'] . ';text-align:' . ( $rtl ? 'right' : 'left' ) . ';word-break:break-word;overflow-wrap:anywhere;">' . $this->lines( (string) $line ) . '</div></div>';
            }

            $files = array();
            foreach ( isset( $block['files'] ) && is_array( $block['files'] ) ? $block['files'] : array() as $file ) {
                if ( ! empty( $file['name'] ) && ! empty( $file['url'] ) ) {
                    $bubbles .= '<div style="margin:6px 0 0;font-size:13px;line-height:18px;"><a href="' . esc_url( (string) $file['url'] ) . '" class="wplus-email-text" style="' . $this->ink( $colors ) . '">' . esc_html( (string) $file['name'] ) . '</a></div>';
                    $files[]  = $file['name'] . ': ' . $file['url'];
                }
            }

            $meta = '<strong class="wplus-email-text" style="font-weight:600;' . $this->ink( $colors ) . '">' . esc_html( $name ) . '</strong>'
                . ( '' === $time ? '' : '<span class="wplus-email-muted" style="color:' . $colors['muted'] . ';"> &middot; ' . esc_html( $time ) . '</span>' );

            $text[] = $name . ( '' === $time ? '' : ' · ' . $time ) . "\n" . implode( "\n", array_merge( array_map( 'strval', $lines ), $files ) );

            return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:0 0 16px;"><tr>'
                . '<td width="36" valign="top" style="width:36px;padding-' . $end . ':12px;vertical-align:top;">' . $face . '</td>'
                . '<td valign="top" style="vertical-align:top;font-family:' . self::FONT . ';">'
                . '<div style="margin:0 0 6px;font-size:14px;line-height:20px;">' . $meta . '</div>'
                . $bubbles
                . '</td></tr></table>';
        }

        private function faces( array $block, $rtl )
        {
            $people = isset( $block['people'] ) && is_array( $block['people'] ) ? array_slice( $block['people'], 0, 6 ) : array();
            $end    = $rtl ? 'left' : 'right';
            $cells  = '';

            foreach ( $people as $person ) {
                $name   = isset( $person['name'] ) ? (string) $person['name'] : '';
                $cells .= '<td width="36" valign="middle" style="width:36px;padding-' . $end . ':8px;vertical-align:middle;" title="' . esc_attr( $name ) . '">'
                    . $this->face( $name, isset( $person['avatar'] ) ? (string) $person['avatar'] : '' )
                    . '</td>';
            }

            if ( '' === $cells ) {
                return '';
            }

            return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;"><tr>' . $cells . '</tr></table>';
        }

        private function stats( array $block, array $colors, $rtl, array &$text )
        {
            $items = array();

            foreach ( isset( $block['items'] ) && is_array( $block['items'] ) ? $block['items'] : array() as $item ) {
                $value = isset( $item['value'] ) ? trim( (string) $item['value'] ) : '';
                $label = isset( $item['label'] ) ? trim( (string) $item['label'] ) : '';

                if ( '' !== $value || '' !== $label ) {
                    $items[] = array( $value, $label );
                }
            }

            if ( empty( $items ) ) {
                return '';
            }

            $title = isset( $block['title'] ) ? trim( (string) $block['title'] ) : '';
            $start = $rtl ? 'right' : 'left';
            $end   = $rtl ? 'left' : 'right';
            $width = (int) floor( 100 / count( $items ) );
            $cells = '';
            $said  = array();

            foreach ( $items as $index => $item ) {
                $gap    = ( $index > 0 ? 'padding-' . $start . ':4px;' : '' ) . ( $index < count( $items ) - 1 ? 'padding-' . $end . ':4px;' : '' );
                $cells .= '<td width="' . $width . '%" valign="top" style="width:' . $width . '%;' . $gap . 'vertical-align:top;">'
                    . '<div class="wplus-email-tile" style="background:' . $colors['bubble'] . ';border-radius:12px;padding:12px 16px;font-family:' . self::FONT . ';">'
                    . '<div class="wplus-email-text" style="font-size:22px;line-height:28px;font-weight:700;color:' . $colors['text'] . ';">' . esc_html( $item[0] ) . '</div>'
                    . '<div class="wplus-email-muted" style="font-size:13px;line-height:18px;color:' . $colors['muted'] . ';">' . esc_html( $item[1] ) . '</div>'
                    . '</div></td>';
                $said[] = $item[1] . ': ' . $item[0];
            }

            $text[] = ( '' === $title ? '' : $title . "\n" ) . implode( ' · ', $said );

            return ( '' === $title ? '' : '<div class="wplus-email-muted" style="margin:0 0 8px;font-size:13px;line-height:18px;color:' . $colors['muted'] . ';">' . esc_html( $title ) . '</div>' )
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:0 0 24px;"><tr>' . $cells . '</tr></table>';
        }

        private function face( $name, $avatar, $letters = '', array $given = array() )
        {
            if ( '' !== $avatar ) {
                return '<img src="' . esc_url( $avatar ) . '" width="36" height="36" alt="" style="display:block;width:36px;height:36px;border-radius:50%;border:0;outline:none;">';
            }

            $tint = self::INITIALS[ abs( crc32( $name ) ) % count( self::INITIALS ) ];
            $back = isset( $given['background'] ) ? $this->hex( $given['background'] ) : '';
            $ink  = isset( $given['ink'] ) ? $this->hex( $given['ink'] ) : '';

            if ( '' !== $back && '' !== $ink ) {
                $tint = array( $back, $ink );
            }

            $letters = trim( wp_strip_all_tags( (string) $letters ) );
            $letters = '' === $letters ? $this->initials( $name ) : ( function_exists( 'mb_substr' ) ? mb_substr( $letters, 0, 2, 'UTF-8' ) : substr( $letters, 0, 2 ) );

            return '<table role="presentation" aria-hidden="true" width="36" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;mso-table-lspace:0;mso-table-rspace:0;"><tr>'
                . '<td width="36" height="36" align="center" valign="middle" style="width:36px;height:36px;padding:0;border-radius:50%;background:' . $tint[0] . ';color:' . $tint[1] . ';font-family:' . self::FONT . ';font-size:14px;font-weight:600;line-height:14px;mso-line-height-rule:exactly;text-align:center;vertical-align:middle;">'
                . esc_html( $letters )
                . '</td></tr></table>';
        }

        private function button( $label, $url, array $colors )
        {
            return '<table role="presentation" class="wplus-email-button-table" cellpadding="0" cellspacing="0" border="0" style="margin:12px 0 0;"><tr>'
                . '<td bgcolor="' . $colors['accent'] . '" style="background:' . $colors['accent'] . ';border-radius:10px;text-align:center;">'
                . '<a href="' . esc_url( $url ) . '" class="wplus-email-button" target="_blank" style="display:inline-block;padding:13px 26px;border:1px solid ' . $colors['accent'] . ';border-radius:10px;font-family:' . self::FONT . ';font-size:15px;line-height:20px;font-weight:600;color:' . $colors['on_accent'] . ';text-decoration:none;">' . esc_html( $label ) . '</a>'
                . '</td></tr></table>';
        }

        private function footer( array $footer, array $colors, array &$text )
        {
            $rows  = array();
            $plain = array();

            foreach ( $footer as $line ) {
                if ( ! empty( $line['links'] ) && is_array( $line['links'] ) ) {
                    $links = array();
                    $words = array();

                    foreach ( $line['links'] as $link ) {
                        if ( empty( $link['label'] ) || empty( $link['url'] ) ) {
                            continue;
                        }

                        $links[] = '<a href="' . esc_url( $link['url'] ) . '" class="wplus-email-footer" style="color:' . $colors['footer'] . ';text-decoration:underline;">' . esc_html( $link['label'] ) . '</a>';
                        $words[] = $link['label'] . ': ' . $link['url'];
                    }

                    if ( ! empty( $links ) ) {
                        $rows[]  = implode( ' &nbsp;&middot;&nbsp; ', $links );
                        $plain[] = implode( "\n", $words );
                    }
                } elseif ( isset( $line['text'] ) && '' !== trim( (string) $line['text'] ) ) {
                    $rows[]  = $this->lines( (string) $line['text'] );
                    $plain[] = (string) $line['text'];
                } elseif ( isset( $line['html'] ) && '' !== trim( (string) $line['html'] ) ) {
                    $markup  = wp_kses_post( (string) $line['html'] );
                    $rows[]  = $markup;
                    $plain[] = $this->plain( $markup );
                }
            }

            if ( empty( $rows ) ) {
                return '';
            }

            $text[] = "--\n" . implode( "\n", $plain );

            return implode( '<div style="height:6px;line-height:6px;font-size:6px;">&nbsp;</div>', $rows );
        }

        private function styles( $dark )
        {
            $css = '@media only screen and (max-width:600px){'
                . ( $this->letter ? '' : '.wplus-email-outer{padding:20px 10px !important;}' )
                . ( $this->letter ? '' : '.wplus-email-card{padding:24px 20px !important;border-radius:14px !important;}' )
                . '.wplus-email-button-table{width:100% !important;}'
                . '.wplus-email-button{display:block !important;text-align:center !important;}'
                . '}';

            if ( $this->letter ) {
                $muted = self::DARK['muted'];

                return ':root{color-scheme:light dark;supported-color-schemes:light dark;}' . $css
                    . '@media (prefers-color-scheme:dark){.wplus-email-muted,.wplus-email-footer{color:' . $muted . ' !important;}}'
                    . '[data-ogsc] .wplus-email-muted,[data-ogsc] .wplus-email-footer{color:' . $muted . ' !important;}';
            }

            if ( ! $dark ) {
                return $css;
            }

            $d     = self::DARK;
            $rules = '.wplus-email-page{background:' . $d['page'] . ' !important;}'
                . '.wplus-email-card{background:' . $d['card'] . ' !important;border-color:' . $d['border'] . ' !important;}'
                . '.wplus-email-text,.wplus-email-brand{color:' . $d['text'] . ' !important;}'
                . '.wplus-email-muted,.wplus-email-footer{color:' . $d['muted'] . ' !important;}'
                . '.wplus-email-bubble{background:' . $d['bubble'] . ' !important;color:' . $d['text'] . ' !important;}'
                . '.wplus-email-tile{background:' . $d['bubble'] . ' !important;}';

            $outlook = '[data-ogsb] .wplus-email-page{background:' . $d['page'] . ' !important;}'
                . '[data-ogsb] .wplus-email-card{background:' . $d['card'] . ' !important;border-color:' . $d['border'] . ' !important;}'
                . '[data-ogsb] .wplus-email-bubble,[data-ogsb] .wplus-email-tile{background:' . $d['bubble'] . ' !important;}'
                . '[data-ogsc] .wplus-email-text,[data-ogsc] .wplus-email-brand,[data-ogsc] .wplus-email-bubble{color:' . $d['text'] . ' !important;}'
                . '[data-ogsc] .wplus-email-muted,[data-ogsc] .wplus-email-footer{color:' . $d['muted'] . ' !important;}';

            return ':root{color-scheme:light dark;supported-color-schemes:light dark;}' . $css . '@media (prefers-color-scheme:dark){' . $rules . '}' . $outlook;
        }

        private function line_styles( $dark, $card )
        {
            if ( ! $dark && ! $this->letter ) {
                return '';
            }

            $d     = self::DARK;
            $lines = array(
                'wplus-email-line' => $d['border'],
                'wplus-email-edge' => $this->mix( $d['card'], $d['text'], 0.24 ),
            );
            $rules = '';

            foreach ( $lines as $class => $color ) {
                if ( false !== strpos( $card, $class ) ) {
                    $rules .= '.' . $class . '{border-color:' . $color . ' !important;}';
                }
            }

            return '' === $rules ? '' : '@media (prefers-color-scheme:dark){' . $rules . '}' . preg_replace( '/(^|\})\./', '$1[data-ogsb] .', $rules );
        }

        private function ink( array $colors )
        {
            return $this->letter ? '' : 'color:' . $colors['text'] . ';';
        }

        private function colors( array $given )
        {
            $colors = array();

            foreach ( self::LIGHT as $key => $fallback ) {
                $hex            = isset( $given[ $key ] ) ? $this->hex( $given[ $key ] ) : '';
                $colors[ $key ] = '' === $hex ? $fallback : $hex;
            }

            $colors['border']    = $this->mix( $colors['card'], $colors['text'], 0.1 );
            $colors['bubble']    = $this->mix( $colors['card'], $colors['text'], $this->luminance( $colors['card'] ) < 0.2 ? 0.1 : 0.055 );
            $colors['muted']     = $this->mix( $colors['text'], $colors['card'], 0.42 );
            $colors['footer']    = $this->mix( $colors['text'], $colors['page'], 0.45 );
            $colors['on_accent'] = $this->contrast( $colors['accent'], '#ffffff' ) >= $this->contrast( $colors['accent'], '#18181b' ) ? '#ffffff' : '#18181b';
            $colors['rule']      = $this->mix( $colors['card'], $colors['text'], 0.07 );
            $colors['edge']      = $this->mix( $colors['card'], $colors['text'], 0.24 );

            return $colors;
        }

        private function hex( $color )
        {
            $color = strtolower( trim( (string) $color ) );

            if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $short ) ) {
                return '#' . $short[1] . $short[1] . $short[2] . $short[2] . $short[3] . $short[3];
            }

            return preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : '';
        }

        private function rgb( $hex )
        {
            return array( hexdec( substr( $hex, 1, 2 ) ), hexdec( substr( $hex, 3, 2 ) ), hexdec( substr( $hex, 5, 2 ) ) );
        }

        private function mix( $from, $to, $amount )
        {
            $a = $this->rgb( $from );
            $b = $this->rgb( $to );

            return sprintf(
                '#%02x%02x%02x',
                (int) round( $a[0] + ( $b[0] - $a[0] ) * $amount ),
                (int) round( $a[1] + ( $b[1] - $a[1] ) * $amount ),
                (int) round( $a[2] + ( $b[2] - $a[2] ) * $amount )
            );
        }

        private function luminance( $hex )
        {
            $channels = array();

            foreach ( $this->rgb( $hex ) as $value ) {
                $value      = $value / 255;
                $channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
            }

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        }

        private function contrast( $one, $two )
        {
            $a = $this->luminance( $one );
            $b = $this->luminance( $two );

            return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
        }

        private function lines( $text )
        {
            return str_replace( array( "\r\n", "\r", "\n" ), '<br>', esc_html( $text ) );
        }

        private function plain( $html )
        {
            $html = preg_replace( '/<br\s*\/?>/i', "\n", $html );

            return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
        }
    }
}
