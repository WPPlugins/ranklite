<?php
/**
 * RankLite – Fast, Clean SEO
 *
 * Meta hygiene: canonical, robots, duplicates prevention, and cleanup.
 *
 * @package   RankLite
 * @subpackage Meta
 * @since     1.0.0
 * @author    RankLite
 * @license   GPL-2.0-or-later
 * @link      https://ranklite.org
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Meta_Hygiene' ) ) :

class RankLite_Meta_Hygiene {

	/**
	 * Initialize meta hygiene hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Register the meta hygiene meta box.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register_box() {
		$screens = apply_filters( 'ranklite_meta_checks_screens', array( 'post', 'page' ) );

		foreach ( $screens as $screen ) {
			add_meta_box(
				'ranklite_meta_hygiene',
				__( 'RankLite – Meta Hygiene', 'ranklite' ),
				array( __CLASS__, 'render' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	/**
	 * Enqueue inline CSS/JS for the meta hygiene box on supported edit screens.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$screens = apply_filters( 'ranklite_meta_checks_screens', array( 'post', 'page' ) );
		if ( ! in_array( $screen->post_type, $screens, true ) ) {
			return;
		}

		$version = defined( 'RANKLITE_VERSION' ) ? RANKLITE_VERSION : '1.0.0';

		// --- Inline CSS ----------------------------------------------------
		wp_register_style(
			'ranklite-meta-hygiene',
			false,
			array(),
			$version
		);
		wp_enqueue_style( 'ranklite-meta-hygiene' );

		$css = '
		.rl-mc{font-size:12px;line-height:1.45}
		.rl-mc .row{display:flex;justify-content:space-between;margin:4px 0}
		.rl-chip{display:inline-block;padding:2px 6px;border-radius:4px;font-weight:600;margin:2px 6px 0 0}
		.rl-chip.ok{background:#e7f5ee;color:#0f5132}
		.rl-chip.warn{background:#fff3cd;color:#664d03}
		.rl-chip.error{background:#f8d7da;color:#842029}
		.rl-chip.info{background:#e7f1ff;color:#0c3b7a}
		';

		wp_add_inline_style( 'ranklite-meta-hygiene', $css );

		// --- Inline JS -----------------------------------------------------

		$missing_title       = esc_js( __( 'Missing title.', 'ranklite' ) );
		$title_too_long      = esc_js( __( 'Title may be too long (60+).', 'ranklite' ) );
		$missing_description = esc_js( __( 'Missing meta description.', 'ranklite' ) );
		$description_too_long = esc_js( __( 'Description may be too long (160+).', 'ranklite' ) );
		$no_h1               = esc_js( __( 'No H1 found in content.', 'ranklite' ) );
		/* translators: %d is the number of H1 headings detected. */
		$multiple_h1         = esc_js( __( 'Multiple H1s found (%d).', 'ranklite' ) );
		$looks_good          = esc_js( __( 'Looks good!', 'ranklite' ) );

		wp_register_script(
			'ranklite-meta-hygiene',
			false,
			array(),
			$version,
			true
		);
		wp_enqueue_script( 'ranklite-meta-hygiene' );

		$js = "
		(function(){
			function stripTags(s){
				var el = document.createElement('div');
				el.innerHTML = s || '';
				return (el.textContent || el.innerText || '').trim();
			}

			function getClassicContent(){
				var ta = document.getElementById('content');
				if (ta) {
					return ta.value || '';
				}
				try {
					if (window.tinymce && tinymce.activeEditor) {
						return tinymce.activeEditor.getContent({format:'raw'}) || '';
					}
				} catch(e){}
				return '';
			}

			function getGutenbergContent(){
				try {
					if (window.wp && wp.data) {
						return wp.data.select('core/editor').getEditedPostContent() || '';
					}
				} catch(e){}
				return '';
			}

			function countH1(html){
				return (html.match(/<h1\\b[^>]*>/gi) || []).length;
			}

			function stateFromDom(){
				var tInp = document.querySelector('input[name=\"_ranklite_title\"]');
				var dInp = document.querySelector('textarea[name=\"_ranklite_description\"]');

				var tVal = tInp ? tInp.value : '';
				if (!tVal) {
					var titleFld = document.getElementById('title') || document.querySelector('input.editor-post-title__input');
					if (titleFld) {
						tVal = titleFld.value || titleFld.textContent || '';
					}
				}

				var dVal = dInp ? dInp.value : '';
				var html = getGutenbergContent() || getClassicContent();
				var h1   = countH1(html);

				return {
					tLen: stripTags(tVal).length,
					dLen: stripTags(dVal).length,
					h1:   h1
				};
			}

			function render(){
				var s  = stateFromDom();
				var t  = document.getElementById('rl-hyg-title');
				var d  = document.getElementById('rl-hyg-desc');
				var h  = document.getElementById('rl-hyg-h1');
				var c  = document.getElementById('rl-hyg-chips');

				if (t) { t.textContent = s.tLen; }
				if (d) { d.textContent = s.dLen; }
				if (h) { h.textContent = s.h1; }

				if (!c) {
					return;
				}

				var chips = [];

				if (s.tLen === 0) {
					chips.push(['error', '{$missing_title}']);
				}
				if (s.tLen > 60) {
					chips.push(['warn', '{$title_too_long}']);
				}
				if (s.dLen === 0) {
					chips.push(['warn', '{$missing_description}']);
				}
				if (s.dLen > 160) {
					chips.push(['warn', '{$description_too_long}']);
				}
				if (s.h1 === 0) {
					chips.push(['info', '{$no_h1}']);
				}
				if (s.h1 > 1) {
					chips.push(['warn', '{$multiple_h1}'.replace('%d', s.h1)]);
				}

				if (!chips.length) {
					c.innerHTML = '<p class=\"rl-chip ok\">{$looks_good}</p>';
				} else {
					c.innerHTML = chips.map(function(chip){
						return '<p class=\"rl-chip ' + chip[0] + '\">' + chip[1] + '</p>';
					}).join('');
				}
			}

			// Update on edits of RankLite fields.
			document.addEventListener('input', function(e){
				var name = e.target && e.target.getAttribute && e.target.getAttribute('name');
				if (name === '_ranklite_title' || name === '_ranklite_description') {
					render();
				}
			});

			// Classic editor content field.
			var classic = document.getElementById('content');
			if (classic) {
				classic.addEventListener('input', render);
			}

			// Gutenberg subscription (if available).
			if (window.wp && wp.data && wp.data.subscribe) {
				wp.data.subscribe(function(){
					render();
				});
			}

			// Fallback: debounce on keyup anywhere.
			var raf;
			function schedule(){
				if (typeof cancelAnimationFrame === 'function') {
					cancelAnimationFrame(raf);
				}
				if (typeof requestAnimationFrame === 'function') {
					raf = requestAnimationFrame(render);
				} else {
					render();
				}
			}
			document.addEventListener('keyup', schedule);

			// Initial render.
			render();
		})();";

		wp_add_inline_script( 'ranklite-meta-hygiene', $js );
	}

	/**
 * Render the meta hygiene meta box.
 *
 * @since 1.0.0
 * @param WP_Post $post Post object.
 * @return void
 */
public static function render( $post ) {
	$title_check = get_post_meta( $post->ID, '_ranklite_title', true );
	if ( ! $title_check ) {
		$title_check = get_the_title( $post );
	}

	$desc_check = get_post_meta( $post->ID, '_ranklite_description', true );
	if ( ! $desc_check ) {
		$desc_check = has_excerpt( $post )
			? $post->post_excerpt
			: wp_strip_all_tags( wp_trim_words( $post->post_content, 40, '' ) );
	}

	$title_len = mb_strlen( wp_strip_all_tags( (string) $title_check ) );
	$desc_len  = mb_strlen( wp_strip_all_tags( (string) $desc_check ) );
	$h1_count  = preg_match_all( '/<h1\b[^>]*>/i', (string) $post->post_content );
	$post_id   = absint( $post->ID );
	?>
	<div class="rl-mc" id="rl-hyg-box" data-post-id="<?php echo esc_attr( $post_id ); ?>">
		<div class="row">
			<span><?php esc_html_e( 'Title length', 'ranklite' ); ?></span>
			<span id="rl-hyg-title"><?php echo esc_html( (string) (int) $title_len ); ?></span>
		</div>
		<div class="row">
			<span><?php esc_html_e( 'Description length', 'ranklite' ); ?></span>
			<span id="rl-hyg-desc"><?php echo esc_html( (string) (int) $desc_len ); ?></span>
		</div>
		<div class="row">
			<span><?php esc_html_e( 'H1 in content', 'ranklite' ); ?></span>
			<span id="rl-hyg-h1"><?php echo esc_html( (string) (int) $h1_count ); ?></span>
		</div>
		<div id="rl-hyg-chips" style="margin-top:6px"></div>
		<p style="margin-top:8px">
			<a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Preview page', 'ranklite' ); ?>
			</a>
		</p>
	</div>
	<?php
}

}

endif;
