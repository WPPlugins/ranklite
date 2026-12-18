<?php

/**
 * RankLite – Fast, Clean SEO
 *
 * Bulk Editor admin screen: batch editing titles and descriptions.
 *
 * @package   RankLite
 * @subpackage Admin
 * @since     1.0.0
 * @author    RankLite
 * @license   GPL-2.0-or-later
 * @link      https://ranklite.org
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'RankLite_Bulk_Editor' ) ) :

class RankLite_Bulk_Editor {
/**
 * Initialize bulk editor hooks and menu.
 *
 * @since 1.0.0
 * @return void
 */


    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
        add_action( 'admin_post_ranklite_bulk_save', [ __CLASS__, 'handle_save' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
    }
/**
 * Initialize bulk editor hooks and menu.
 *
 * @since 1.0.0
 * @return mixed
 */

    public static function menu() {
        add_submenu_page(
            'ranklite-dashboard',
            __( 'Bulk Editor', 'ranklite' ),
            __( 'Bulk Editor', 'ranklite' ),
            'manage_options',
            'ranklite-bulk',
            [ __CLASS__, 'render' ]
        );
    }
/**
 * Retrieve posts for bulk editing.
 *
 * @since 1.0.0
 * @return array
 */


    protected static function get_posts_query_args() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading admin list filters (safe with sanitization)
    $ptype = isset( $_GET['ptype'] ) ? sanitize_key( wp_unslash( $_GET['ptype'] ) ) : 'post';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading admin list filters (safe with sanitization)
    $search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading admin list filters (safe with sanitization)
    $paged_raw = isset( $_GET['paged'] ) ? sanitize_text_field( wp_unslash( $_GET['paged'] ) ) : '1';
    $paged     = max( 1, absint( $paged_raw ) );

    $per_page = 20;

    return [
        'post_type'           => $ptype,
        'post_status'         => 'publish',
        'orderby'             => 'date',
        'order'               => 'DESC',
        'posts_per_page'      => $per_page,
        'paged'               => $paged,
        's'                   => $search,
        'ignore_sticky_posts' => true,
    ];
}

/**
 * Bulk editor helper.
 *
 * @since 1.0.0
 * @param mixed $hook Parameter.
 * @return mixed
 */

    public static function enqueue( $hook ) {
    // Only on our screen
    if ( false === strpos( (string) $hook, 'ranklite-bulk' ) ) {
        return;
    }

    // apiFetch + nonce plumbing
    wp_enqueue_script( 'wp-api-fetch' );


        // Inline helper (no separate file needed)
        $vars = [
            'restRoot' => trailingslashit( rest_url() ),
            'nonce'    => wp_create_nonce('wp_rest'),
            'enabled'  => ( defined('RANKLITE_PRO') && RANKLITE_PRO && apply_filters('ranklite_ai_available', true) ) ? 1 : 0,
        ];
        $ver = defined( 'RANKLITE_VERSION' ) ? RANKLITE_VERSION : '1.0.0';

wp_register_script(
    'ranklite-bulk-ai-inline',
    '',
    [],
    $ver,
    true
);

        wp_add_inline_script( 'ranklite-bulk-ai-inline', 'window.RankLiteBulkAI='.wp_json_encode($vars).';' );
        wp_add_inline_script( 'ranklite-bulk-ai-inline', self::js(), 'after' );
        wp_enqueue_script( 'ranklite-bulk-ai-inline' );

        // Optional: reuse Free admin CSS if present (for consistent look)
        if ( defined('RANKLITE_VERSION') && defined('RANKLITE_URL') ) {
            wp_enqueue_style( 'ranklite-admin', RANKLITE_URL . 'assets/admin.css', [], RANKLITE_VERSION );
        }
    }
/**
 * Bulk editor helper.
 *
 * @since 1.0.0
 * @return mixed
 */

    private static function js() {
    // Return JS as a plain single-quoted string (no heredoc/nowdoc).
    // Single-quoted strings can span multiple lines safely.
    return '(function(){
  function post(path, data){
    const root  = (window.wpApiSettings?.root || window._wpAPISettings?.root || window.RankLiteBulkAI?.restRoot || \'/wp-json/\').replace(/\/$/, \'\');
    const nonce = window.wpApiSettings?.nonce || window._wpAPISettings?.nonce || window.RankLiteBulkAI?.nonce || \'\';
    const url   = root + \'/ranklite-pro/v1/ai\';

    if (window.wp && wp.apiFetch) {
      return wp.apiFetch({ path: \'/ranklite-pro/v1/ai\', method: \'POST\', data });
    }
    return fetch(url, {
      method: \'POST\',
      headers: { \'Content-Type\':\'application/json\', \'X-WP-Nonce\': nonce },
      credentials: \'same-origin\',
      body: JSON.stringify(data)
    }).then(r => r.json());
  }

  function applyValue(input, val){
    if (!input) return;
    input.value = val || \'\';
    input.setAttribute(\'value\', input.value);
    input.dispatchEvent(new Event(\'input\',  { bubbles:true }));
    input.dispatchEvent(new Event(\'change\', { bubbles:true }));
  }

  function onClick(e){
    const btn = e.target.closest(\'.ranklite-bulk-ai-btn\');
    if (!btn) return;
    e.preventDefault(); e.stopPropagation();

    if (!Number(window.RankLiteBulkAI?.enabled)) return;

    const pid   = Number(btn.getAttribute(\'data-post-id\') || 0);
    const cap   = btn.getAttribute(\'data-capability\') || \'\';
    const tgtId = btn.getAttribute(\'data-target-id\') || \'\';
    if (!pid || !cap || !tgtId) return;

    const input = document.getElementById(tgtId);
    const orig  = btn.textContent;
    btn.disabled = true;
    btn.textContent = \'Generating…\';

    post(\'/ranklite-pro/v1/ai\', { post_id: pid, capability: cap })
      .then(res => {
        if (!res || !res.ok) throw new Error(\'AI error\');
        if (cap === \'rewrite_title\' && res.values?.title) {
          applyValue(input, res.values.title);
        } else if (cap === \'rewrite_description\' && res.values?.meta_description) {
          applyValue(input, res.values.meta_description);
        }
        btn.textContent = \'Generated ✓\';
      })
      .catch(err => {
        console.error(\'[RankLite Bulk AI]\', err);
        btn.textContent = \'Failed ✕\';
      })
      .finally(() => {
        setTimeout(() => { btn.textContent = orig; btn.disabled = false; }, 900);
      });
  }

  document.addEventListener(\'click\', onClick);
})();';
}


/**
 * Render the Bulk Editor admin page.
 *
 * @since 1.0.0
 * @return mixed
 */

    public static function render() {
        if ( ! current_user_can('manage_options') ) return;

        $args = self::get_posts_query_args();
        $q    = new WP_Query( $args );

        $ptype   = $args['post_type'];
		$search  = $args['s'];
		$paged   = isset( $args['paged'] ) ? (int) $args['paged'] : 1;
		$perpage = $args['posts_per_page'];

        $total   = (int) $q->found_posts;
        $maxpage = max(1, (int) $q->max_num_pages);

        $ai_enabled = ( defined('RANKLITE_PRO') && RANKLITE_PRO && apply_filters('ranklite_ai_available', true) );

        echo '<div class="wrap ranklite-wrap">';
        if ( method_exists( 'RankLite_Admin', 'render_header' ) ) {
            RankLite_Admin::render_header('ranklite-bulk');
        } else {
            echo '<h1>RankLite – ' . esc_html__('Bulk Editor','ranklite') . '</h1>';
        }

        // Filters / search
        echo '<form method="get" action="" class="ranklite-card" style="margin-bottom:12px">';
        echo '<input type="hidden" name="page" value="ranklite-bulk" />';
        echo '<label>'.esc_html__('Post type','ranklite').': ';
        echo '<select name="ptype">';
        foreach ( get_post_types( ['public'=>true], 'objects' ) as $slug => $obj ) {
            echo '<option value="'.esc_attr($slug).'" '.selected($slug,$ptype,false).'>'.esc_html($obj->labels->name).'</option>';
        }
        echo '</select></label> ';
        echo '<label style="margin-left:8px">'.esc_html__('Search','ranklite').': ';
        echo '<input type="search" name="s" value="'.esc_attr($search).'" />';
        echo '</label> ';
        submit_button( __('Filter','ranklite'), 'secondary', '', false );
        echo '</form>';

        // Save form
        echo '<form method="post" action="'.esc_url( admin_url('admin-post.php') ).'" class="ranklite-card">';
        wp_nonce_field( 'ranklite_bulk_save', '_ranklite_bulk_nonce' );
        echo '<input type="hidden" name="action" value="ranklite_bulk_save" />';
        echo '<input type="hidden" name="ptype" value="'.esc_attr($ptype).'" />';
        echo '<input type="hidden" name="paged" value="'.(int)$paged.'" />';

        if ( ! $ai_enabled ) {
            echo '<div class="notice notice-info" style="margin-bottom:10px;"><p>';
            echo esc_html__( 'Tip: Activate RankLite Pro to enable one-click AI suggestions in the bulk editor.', 'ranklite' );
            echo '</p></div>';
        }

        // Table
        echo '<table class="widefat striped">';
        echo '<thead><tr>';
        echo '<th style="width:42px">#</th>';
        echo '<th>'.esc_html__('Title','ranklite').'</th>';
        echo '<th style="width:30%;">'.esc_html__('SEO Title','ranklite').'</th>';
        echo '<th style="width:40%;">'.esc_html__('Meta Description','ranklite').'</th>';
        echo '</tr></thead><tbody>';

        if ( $q->have_posts() ) {
            $i = ($paged-1)*$perpage;
            while ( $q->have_posts() ) { $q->the_post();
                $i++;
                $pid     = get_the_ID();
                $seo_t   = get_post_meta( $pid, '_ranklite_title', true );
                $seo_d   = ranklite_saved_description( $pid );
                $t_id    = 'rlb-title-'.$pid;
                $d_id    = 'rlb-desc-'.$pid;

                echo '<tr>';
                echo '<td>'.(int)$i.'</td>';

                echo '<td><a href="'.esc_url( get_edit_post_link($pid) ).'">'.esc_html( get_the_title() ).'</a><br>';
                echo '<code>'.esc_html( get_permalink() ).'</code></td>';

                // SEO Title cell + AI button
                echo '<td>';
                echo '<input type="text" id="'.esc_attr($t_id).'" name="ranklite_bulk['.(int)$pid.'][title]" value="'.esc_attr($seo_t).'" class="widefat" maxlength="300">';
                echo '<div style="margin-top:6px">';
                echo '<button type="button" class="button button-small ranklite-bulk-ai-btn'.($ai_enabled?'':' disabled').'" '
                    .' data-post-id="'.(int)$pid.'" data-capability="rewrite_title" data-target-id="'.esc_attr($t_id).'"'
                    .( $ai_enabled ? '' : ' disabled aria-disabled="true"' )
                    .'>'.esc_html__('AI: Suggest Title','ranklite').'</button>';
                echo '</div>';
                echo '</td>';

                // Meta Description cell + AI button
                echo '<td>';
                echo '<textarea id="'.esc_attr($d_id).'" name="ranklite_bulk['.(int)$pid.'][desc]" rows="2" class="widefat" maxlength="500">'.esc_textarea($seo_d).'</textarea>';
                echo '<div style="margin-top:6px">';
                echo '<button type="button" class="button button-small ranklite-bulk-ai-btn'.($ai_enabled?'':' disabled').'" '
                    .' data-post-id="'.(int)$pid.'" data-capability="rewrite_description" data-target-id="'.esc_attr($d_id).'"'
                    .( $ai_enabled ? '' : ' disabled aria-disabled="true"' )
                    .'>'.esc_html__('AI: Suggest Description','ranklite').'</button>';
                echo '</div>';
                echo '</td>';

                echo '</tr>';
            }
            wp_reset_postdata();
        } else {
            echo '<tr><td colspan="4">'.esc_html__('No posts found.','ranklite').'</td></tr>';
        }

        echo '</tbody></table>';

        // Pagination
        $maxpage = max(1, (int) $q->max_num_pages);
        if ( $maxpage > 1 ) {
            $base_url = remove_query_arg( ['paged'], add_query_arg( ['page'=>'ranklite-bulk','ptype'=>$ptype,'s'=>$search], admin_url('admin.php') ) );
            echo '<div class="tablenav"><div class="tablenav-pages">';
            echo wp_kses_post( paginate_links([
                'base'      => add_query_arg('paged','%#%', $base_url),
                'format'    => '',
                'current'   => $paged,
                'total'     => $maxpage,
                'prev_text' => '«',
                'next_text' => '»',
            ]) );
echo '</div></div>';
        }

        submit_button( __('Save Changes','ranklite') );
        echo '</form>';

        echo '</div>';
    }
    /**
 * Handle Bulk Editor form submission.
 *
 * @since 1.0.0
 * @return void
 */
public static function handle_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied', 'ranklite' ) );
	}

	check_admin_referer( 'ranklite_bulk_save', '_ranklite_bulk_nonce' );

	$items_raw = array();
	if ( isset( $_POST['ranklite_bulk'] ) && is_array( $_POST['ranklite_bulk'] ) ) {
		$items_raw = wp_unslash( $_POST['ranklite_bulk'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized item-by-item below.
		$items_raw = is_array( $items_raw ) ? $items_raw : array();
	}

	$items = array();

	foreach ( $items_raw as $pid => $vals ) {
		$pid = absint( $pid );
		if ( 0 === $pid ) {
			continue;
		}

		if ( ! current_user_can( 'edit_post', $pid ) ) {
			continue;
		}

		if ( ! is_array( $vals ) ) {
			continue;
		}

		$title_raw = isset( $vals['title'] ) ? $vals['title'] : '';
		$desc_raw  = isset( $vals['desc'] ) ? $vals['desc'] : '';

		if ( is_array( $title_raw ) || is_object( $title_raw ) ) {
			$title_raw = '';
		}
		if ( is_array( $desc_raw ) || is_object( $desc_raw ) ) {
			$desc_raw = '';
		}

		$title = sanitize_text_field( (string) $title_raw );
		if ( '' !== $title ) {
			$title = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 60 ) : substr( $title, 0, 60 );
		}

		$desc = sanitize_textarea_field( (string) $desc_raw );
		if ( function_exists( 'ranklite_sanitize_desc' ) ) {
			$desc = ranklite_sanitize_desc( $desc );
		}
		if ( '' !== $desc ) {
			$desc = function_exists( 'mb_substr' ) ? mb_substr( $desc, 0, 160 ) : substr( $desc, 0, 160 );
		}

		$items[ $pid ] = array(
			'title' => $title,
			'desc'  => $desc,
		);
	}

	foreach ( $items as $pid => $data ) {
		update_post_meta( $pid, '_ranklite_title', $data['title'] );
		update_post_meta( $pid, '_ranklite_description', wp_slash( $data['desc'] ) );
		delete_post_meta( $pid, '_ranklite_desc' );
	}

	$ptype = isset( $_POST['ptype'] ) ? sanitize_key( wp_unslash( $_POST['ptype'] ) ) : 'post';
	if ( ! post_type_exists( $ptype ) ) {
		$ptype = 'post';
	}

	$paged = isset( $_POST['paged'] ) ? max( 1, absint( wp_unslash( $_POST['paged'] ) ) ) : 1;

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'    => 'ranklite-bulk',
				'ptype'   => $ptype,
				'paged'   => $paged,
				'updated' => '1',
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}






}

add_action( 'plugins_loaded', [ 'RankLite_Bulk_Editor', 'init' ] );

endif;