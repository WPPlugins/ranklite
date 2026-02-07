<?php

/**
 * RankLite – Fast, Clean SEO
 *
 * Gutenberg blocks & block supports for RankLite components.
 *
 * @package   RankLite
 * @subpackage Blocks
 * @since     1.0.0
 * @author    RankLite
 * @license   GPL-2.0-or-later
 * @link      https://ranklite.org
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'RankLite_Blocks' ) ) :

class RankLite_Blocks {
/**
 * Register RankLite blocks and supports.
 *
 * @since 1.0.0
 * @return mixed
 */

    public static function init() {
        add_action( 'init', [ __CLASS__, 'register' ] );
    }
/**
 * Register RankLite blocks and supports.
 *
 * @since 1.0.0
 * @return mixed
 */

    public static function register() {
        if ( ! function_exists( 'register_block_type' ) ) {
            return;
        }
        // Editor JS for both blocks.

$plugin_file = defined( 'RANKLITE_FILE' ) ? RANKLITE_FILE : dirname( __DIR__ ) . '/ranklite.php';
$script_url  = plugins_url( 'assets/blocks/editor.js', $plugin_file );

wp_register_script(
    'ranklite-blocks-editor',
    $script_url,
    [ 'wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-block-editor' ],
    defined( 'RANKLITE_VERSION' ) ? RANKLITE_VERSION : '1.0.0',
    true
);



        // FAQ block
        register_block_type(
            __DIR__ . '/../assets/blocks/faq',
            [
                'editor_script'  => 'ranklite-blocks-editor',
                'render_callback'=> [ __CLASS__, 'render_faq' ],
                'attributes'     => [
                    'items' => [
                        'type' => 'array',
                        'default' => [],
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'q' => [ 'type' => 'string', 'default' => '' ],
                                'a' => [ 'type' => 'string', 'default' => '' ],
                            ],
                        ],
                    ],
                    'title' => [ 'type'=>'string', 'default'=> '' ],
                ],
            ]
        );

        // HowTo block
        register_block_type(
            __DIR__ . '/../assets/blocks/howto',
            [
                'editor_script'  => 'ranklite-blocks-editor',
                'render_callback'=> [ __CLASS__, 'render_howto' ],
                'attributes'     => [
                    'name'  => [ 'type'=>'string', 'default'=> '' ],
                    'steps' => [
                        'type' => 'array',
                        'default' => [],
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'name' => [ 'type' => 'string', 'default' => '' ],
                                'text' => [ 'type' => 'string', 'default' => '' ],
                            ],
                        ],
                    ],
                    // Optional fields if you want to expose later
                    'totalTime' => [ 'type'=>'string', 'default'=> '' ], // ISO 8601 duration (e.g. PT30M)
                    'tool'      => [ 'type'=>'string', 'default'=> '' ],
                    'supply'    => [ 'type'=>'string', 'default'=> '' ],
                ],
            ]
        );
    }

    /* --------------------- RENDER: FAQ --------------------- */
            /**
     * Render callback for FAQ block.
     *
     * @since 1.0.0
     *
     * @param array  $attrs   Block attributes.
     * @param string $content Block content (unused).
     * @return string         HTML + JSON-LD output.
     */
    public static function render_faq( $attrs, $content ) {

        $items = isset($attrs['items']) && is_array($attrs['items']) ? $attrs['items'] : [];
        $title = isset($attrs['title']) ? wp_strip_all_tags( (string) $attrs['title'] ) : '';

        // Filter out empties + sanitize
        $clean = [];
        foreach ( $items as $it ) {
            $q = isset($it['q']) ? wp_strip_all_tags( (string) $it['q'] ) : '';
            $a = isset($it['a']) ? wp_kses_post( (string) $it['a'] ) : '';
            if ( $q !== '' && $a !== '' ) {
                $clean[] = [ 'q' => $q, 'a' => wp_strip_all_tags( $a ) ];
            }
        }
                if ( empty( $clean ) ) {
            return '';
        }


        // Visible HTML (simple dl)
        ob_start();
        echo '<div class="ranklite-faq">';
        if ( $title !== '' ) {
            echo '<h3>' . esc_html( $title ) . '</h3>';
        }
        echo '<dl>';
        foreach ( $clean as $it ) {
            echo '<dt>' . esc_html( $it['q'] ) . '</dt>';
            echo '<dd>' . esc_html( $it['a'] ) . '</dd>';
        }
        echo '</dl></div>';
        $html = ob_get_clean();

        // JSON-LD
        $entities = [];
        foreach ( $clean as $it ) {
            $entities[] = [
                '@type' => 'Question',
                'name'  => $it['q'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text'  => $it['a'],
                ],
            ];
        }
        $faq = [
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            'mainEntity' => $entities,
        ];
        $json = '<script type="application/ld+json">' . wp_json_encode( $faq, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';

        return $html . "\n" . $json;
    }

    /* --------------------- RENDER: HowTo --------------------- */
            /**
     * Render callback for HowTo block.
     *
     * @since 1.0.0
     *
     * @param array  $attrs   Block attributes.
     * @param string $content Block content (unused).
     * @return string         HTML + JSON-LD output.
     */
    public static function render_howto( $attrs, $content ) {

        $name  = isset($attrs['name']) ? wp_strip_all_tags( (string) $attrs['name'] ) : '';
        $steps = isset($attrs['steps']) && is_array($attrs['steps']) ? $attrs['steps'] : [];

        $tt    = isset($attrs['totalTime']) ? trim( (string) $attrs['totalTime'] ) : '';
        $tool  = isset($attrs['tool']) ? wp_strip_all_tags( (string) $attrs['tool'] ) : '';
        $supp  = isset($attrs['supply']) ? wp_strip_all_tags( (string) $attrs['supply'] ) : '';

        $clean = [];
        foreach ( $steps as $s ) {
            $n = isset($s['name']) ? wp_strip_all_tags( (string) $s['name'] ) : '';
            $t = isset($s['text']) ? wp_strip_all_tags( (string) $s['text'] ) : '';
            if ( $n !== '' || $t !== '' ) {
                $clean[] = [ 'name' => $n, 'text' => $t ];
            }
        }
                if ( empty( $clean ) ) {
            return '';
        }


        // Visible HTML
        ob_start();
        echo '<div class="ranklite-howto">';
        if ( $name !== '' ) echo '<h3>' . esc_html( $name ) . '</h3>';
        echo '<ol>';
        foreach ( $clean as $s ) {
            echo '<li>';
            if ( $s['name'] !== '' ) echo '<strong>' . esc_html( $s['name'] ) . ':</strong> ';
            echo esc_html( $s['text'] );
            echo '</li>';
        }
        echo '</ol></div>';
        $html = ob_get_clean();

        // JSON-LD
        $ld_steps = [];
        foreach ( $clean as $s ) {
            $ld_steps[] = [
                '@type' => 'HowToStep',
                'name'  => $s['name'] ?: null,
                'text'  => $s['text'],
            ];
        }
        $howto = array_filter( [
            '@context'   => 'https://schema.org',
            '@type'      => 'HowTo',
            'name'       => $name ?: null,
            'totalTime'  => $tt ?: null,
            'tool'       => $tool ? [ $tool ] : null,
            'supply'     => $supp ? [ $supp ] : null,
            'step'       => $ld_steps,
        ] );

        $json = '<script type="application/ld+json">' . wp_json_encode( $howto, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';

        return $html . "\n" . $json;
    }
}

add_action( 'plugins_loaded', [ 'RankLite_Blocks', 'init' ] );

endif;
