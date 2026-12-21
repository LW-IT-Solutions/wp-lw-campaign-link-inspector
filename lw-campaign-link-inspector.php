<?php
/**
 * Plugin Name: LW Campaign Link Inspector
 * Plugin URI: https://github.com/LW-IT-Solutions/wp-lw-campaign-link-inspector
 * Description: Inspect campaign links (UTM parameters) in WordPress posts, pages and other content types without visitor tracking or external requests.
 * Version: 0.5.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: LW IT Solutions
 * Author URI: https://www.lukaswojcik.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lw-campaign-link-inspector
 *
 * @package CampaignLinkInspector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
define( 'CPLI_VERSION', '0.5.0' );
define( 'CPLI_SLUG', 'lw-campaign-link-inspector' );
require_once __DIR__ . '/includes/class-cpli-inspector.php';

add_action( 'admin_menu', 'cpli_admin_menu' );
add_action( 'admin_enqueue_scripts', 'cpli_admin_assets' );
add_action( 'wp_ajax_cpli_scan', 'cpli_scan' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'cpli_action_links' );
add_filter( 'post_row_actions', 'cpli_row_action', 10, 2 );
add_filter( 'page_row_actions', 'cpli_row_action', 10, 2 );

/** Register a scoped tools screen. */
function cpli_admin_menu() {
	$hook = add_management_page( __( 'LW Campaign Link Inspector', 'lw-campaign-link-inspector' ), __( 'Campaign Links', 'lw-campaign-link-inspector' ), 'manage_options', CPLI_SLUG, 'cpli_admin_page' );
	if ( $hook ) {
		add_action( 'load-' . $hook, 'cpli_help_tabs' );
	}
}

/** URL of the tools screen.
 * @param int $post_id Optional content item to check on arrival.
 * @return string Admin URL.
 */
function cpli_page_url( $post_id = 0 ) {
	$args = array( 'page' => CPLI_SLUG );
	if ( $post_id ) {
		$args['cpli_post'] = (int) $post_id;
	}
	return add_query_arg( $args, admin_url( 'tools.php' ) );
}

/** "Scan links" next to "Deactivate" on the Plugins screen.
 * @param array $links Action links.
 * @return array Action links.
 */
function cpli_action_links( $links ) {
	if ( current_user_can( 'manage_options' ) ) {
		array_unshift( $links, '<a href="' . esc_url( cpli_page_url() ) . '">' . esc_html__( 'Scan links', 'lw-campaign-link-inspector' ) . '</a>' );
	}
	return $links;
}

/** "Check campaign links" in the row actions of supported content lists.
 * @param array   $actions Row actions.
 * @param WP_Post $post    Content item.
 * @return array Row actions.
 */
function cpli_row_action( $actions, $post ) {
	if ( ! $post instanceof WP_Post || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $actions;
	}
	if ( 'trash' === $post->post_status || ! array_key_exists( $post->post_type, cpli_post_types() ) ) {
		return $actions;
	}
	$actions['cpli_check'] = '<a href="' . esc_url( cpli_page_url( $post->ID ) ) . '" aria-label="' . esc_attr(
		/* translators: %s: title of the content item. */
		sprintf( __( 'Check the campaign links of "%s"', 'lw-campaign-link-inspector' ), wp_strip_all_tags( get_the_title( $post ) ) )
	) . '">' . esc_html__( 'Check campaign links', 'lw-campaign-link-inspector' ) . '</a>';
	return $actions;
}

/** Content types that can be inspected: types with an editor that the current user can edit.
 * @return array Post type => label.
 */
function cpli_post_types() {
	$out = array();
	foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
		if ( in_array( $type->name, array( 'attachment', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'wp_font_family', 'wp_font_face' ), true ) ) {
			continue;
		}
		if ( ! post_type_supports( $type->name, 'editor' ) || ! current_user_can( $type->cap->edit_posts ) ) {
			continue;
		}
		$out[ $type->name ] = $type->labels->name;
	}
	return $out;
}

/** Singular label of a content type for the report.
 * @param string $type Post type.
 * @return string Label.
 */
function cpli_type_label( $type ) {
	$object = get_post_type_object( $type );
	return $object ? $object->labels->singular_name : $type;
}

/** Statuses read by a scan.
 * @param bool $unpublished Include drafts, pending, scheduled and private content.
 * @return array Status keys.
 */
function cpli_statuses( $unpublished ) {
	return $unpublished ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : array( 'publish' );
}

/** Contextual help on the tools screen. */
function cpli_help_tabs() {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	$screen->add_help_tab(
		array(
			'id'      => 'cpli-help-use',
			'title'   => __( 'How to use', 'lw-campaign-link-inspector' ),
			'content' => '<p>' . esc_html__( 'Select the content types, then select "Scan all content". The scan reads ten content items per request until the end of the list; "Stop" pauses it and "Continue scan" resumes it. "Read next batch" reads only the next ten items.', 'lw-campaign-link-inspector' ) . '</p><p>' . esc_html__( '"Edit content" opens the editor in a new tab, so the report stays open. After a correction, select "Check again" in the row to read that batch once more.', 'lw-campaign-link-inspector' ) . '</p>',
		)
	);
	$screen->add_help_tab(
		array(
			'id'      => 'cpli-help-groups',
			'title'   => __( 'Groups', 'lw-campaign-link-inspector' ),
			'content' => '<p><strong>' . esc_html__( 'Likely broken', 'lw-campaign-link-inspector' ) . '</strong> – ' . esc_html__( 'the campaign data probably arrives incomplete or wrong.', 'lw-campaign-link-inspector' ) . '</p><p><strong>' . esc_html__( 'Naming to review', 'lw-campaign-link-inspector' ) . '</strong> – ' . esc_html__( 'the link works, but its naming splits reports or may be unintended.', 'lw-campaign-link-inspector' ) . '</p><p><strong>' . esc_html__( 'Recommendation or scope', 'lw-campaign-link-inspector' ) . '</strong> – ' . esc_html__( 'a suggestion or a limit of the scan, not an error.', 'lw-campaign-link-inspector' ) . '</p>',
		)
	);
	$screen->add_help_tab(
		array(
			'id'      => 'cpli-help-keys',
			'title'   => __( 'Keyboard', 'lw-campaign-link-inspector' ),
			'content' => '<p>' . esc_html__( '"/" moves the focus to the filter field. Escape clears the filter field, or stops a running scan when the focus is elsewhere. The parts of the ring and the bars of the chart can be selected with Enter or Space.', 'lw-campaign-link-inspector' ) . '</p>',
		)
	);
	$screen->set_help_sidebar( '<p><strong>' . esc_html__( 'Google Analytics Help', 'lw-campaign-link-inspector' ) . '</strong></p><p>' . esc_html__( 'Campaign URL parameters: article 10917952. Default channel groups: article 9756891. The readme links both articles.', 'lw-campaign-link-inspector' ) . '</p>' );
}

/** Load local assets only on our screen.
 * @param string $hook Current screen.
 */
function cpli_admin_assets( $hook ) {
	if ( 'tools_page_' . CPLI_SLUG !== $hook ) {
		return;
	}
	wp_enqueue_style( 'cpli-admin', plugins_url( 'assets/admin.css', __FILE__ ), array( 'dashicons' ), CPLI_VERSION );
	wp_enqueue_script( 'cpli-admin', plugins_url( 'assets/admin.js', __FILE__ ), array(), CPLI_VERSION, true );
	wp_localize_script(
		'cpli-admin',
		'CPLI',
		array(
			'url'    => admin_url( 'admin-ajax.php' ),
			'nonce'  => wp_create_nonce( 'cpli_scan' ),
			'labels' => CPLI_Inspector::labels(),
			'kinds'  => CPLI_Inspector::kinds(),
			'fixes'  => CPLI_Inspector::fixes(),
			'host'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'text'   => cpli_js_text(),
		)
	);
}

/** Translatable texts of the admin script.
 * @return array Texts.
 */
function cpli_js_text() {
	return array(
		'loading'      => __( 'Reading the next batch…', 'lw-campaign-link-inspector' ),
		/* translators: 1: batch number, 2: number of content items read so far, 3: total number of content items. */
		'progress'     => __( 'Reading batch %1$d – content items read: %2$d of %3$d', 'lw-campaign-link-inspector' ),
		'error'        => __( 'The scan failed. Select "Try again" or reload the page.', 'lw-campaign-link-inspector' ),
		'errorNonce'   => __( 'The security token of this page has expired. Reload the page and start the scan again.', 'lw-campaign-link-inspector' ),
		'errorNet'     => __( 'The server could not be reached. Check the connection and select "Try again".', 'lw-campaign-link-inspector' ),
		'retry'        => __( 'Try again', 'lw-campaign-link-inspector' ),
		'reload'       => __( 'Reload page', 'lw-campaign-link-inspector' ),
		'empty'        => __( 'No findings so far. This is not proof that every link is correct.', 'lw-campaign-link-inspector' ),
		'done'         => __( 'End of the content list.', 'lw-campaign-link-inspector' ),
		'more'         => __( 'More content is available. Select "Continue scan" or "Read next batch".', 'lw-campaign-link-inspector' ),
		/* translators: %d: number of the last batch read. */
		'stopped'      => __( 'Scan stopped after batch %d. Nothing is lost; continue whenever ready.', 'lw-campaign-link-inspector' ),
		'changed'      => __( 'The scan options have changed. Start a new scan to apply them.', 'lw-campaign-link-inspector' ),
		'noTypes'      => __( 'Select at least one content type.', 'lw-campaign-link-inspector' ),
		'startAll'     => __( 'Scan all content', 'lw-campaign-link-inspector' ),
		'startAgain'   => __( 'Scan again', 'lw-campaign-link-inspector' ),
		'continue'     => __( 'Continue scan', 'lw-campaign-link-inspector' ),
		'edit'         => __( 'Edit content', 'lw-campaign-link-inspector' ),
		'view'         => __( 'View', 'lw-campaign-link-inspector' ),
		'newTab'       => __( '(opens in a new tab)', 'lw-campaign-link-inspector' ),
		'again'        => __( 'Check again', 'lw-campaign-link-inspector' ),
		/* translators: %s: title of the content item. */
		'againLabel'   => __( 'Check the batch with "%s" again', 'lw-campaign-link-inspector' ),
		'noTitle'      => __( '(no title)', 'lw-campaign-link-inspector' ),
		'posts'        => __( 'Content items read', 'lw-campaign-link-inspector' ),
		/* translators: %d: total number of content items. */
		'ofTotal'      => __( 'of %d', 'lw-campaign-link-inspector' ),
		'links'        => __( 'Links inspected', 'lw-campaign-link-inspector' ),
		'limits'       => __( 'Partly inspected items', 'lw-campaign-link-inspector' ),
		'batches'      => __( 'Batches read', 'lw-campaign-link-inspector' ),
		'findings'     => __( 'Links with findings', 'lw-campaign-link-inspector' ),
		'all'          => __( 'Show all findings', 'lw-campaign-link-inspector' ),
		/* translators: %s: short name of a check. */
		'filtered'     => __( 'Showing only: %s.', 'lw-campaign-link-inspector' ),
		/* translators: %d: position of the anchor in the content item. */
		'position'     => __( 'Link #%d', 'lw-campaign-link-inspector' ),
		'whole'        => __( 'Whole item', 'lw-campaign-link-inspector' ),
		'noText'       => __( 'Link without text', 'lw-campaign-link-inspector' ),
		'colContent'   => __( 'Content', 'lw-campaign-link-inspector' ),
		'colPosition'  => __( 'Link', 'lw-campaign-link-inspector' ),
		'colUrl'       => __( 'URL (query values omitted)', 'lw-campaign-link-inspector' ),
		'colFinding'   => __( 'Finding', 'lw-campaign-link-inspector' ),
		'fix'          => __( 'Fix:', 'lw-campaign-link-inspector' ),
		/* translators: 1: parameter name found in the link, 2: suggested parameter name. */
		'suggest'      => __( '%1$s – did you mean %2$s?', 'lw-campaign-link-inspector' ),
		'kindCheck'    => __( 'Likely broken', 'lw-campaign-link-inspector' ),
		'kindReview'   => __( 'Naming to review', 'lw-campaign-link-inspector' ),
		'kindHint'     => __( 'Recommendation or scope', 'lw-campaign-link-inspector' ),
		'kindClean'    => __( 'Without findings', 'lw-campaign-link-inspector' ),
		/* translators: 1: number of links, 2: share in percent, 3: group name such as "Likely broken". */
		'ringPart'     => __( '%3$s: %1$d (%2$d %%)', 'lw-campaign-link-inspector' ),
		/* translators: %d: share of links without findings in percent. */
		'ringCenter'   => __( '%d %% without findings', 'lw-campaign-link-inspector' ),
		'ringClean'    => __( 'clean', 'lw-campaign-link-inspector' ),
		'ringFilter'   => __( 'Select a colored part to show only its rows.', 'lw-campaign-link-inspector' ),
		/* translators: %d: number of matching rows. */
		'matches'      => __( 'Matching rows: %d', 'lw-campaign-link-inspector' ),
		/* translators: %d: number of rows with findings. */
		'rowsAll'      => __( 'Rows with findings: %d', 'lw-campaign-link-inspector' ),
		'noMatch'      => __( 'No row matches the filter.', 'lw-campaign-link-inspector' ),
		'resetFilters' => __( 'Reset filters', 'lw-campaign-link-inspector' ),
		/* translators: 1: number of rows shown, 2: number of matching rows. */
		'shown'        => __( 'Rows shown: %1$d of %2$d', 'lw-campaign-link-inspector' ),
		'fieldOk'      => __( 'set', 'lw-campaign-link-inspector' ),
		'fieldEmpty'   => __( 'empty', 'lw-campaign-link-inspector' ),
		'fieldMiss'    => __( 'missing', 'lw-campaign-link-inspector' ),
		'fieldIssue'   => __( 'to review', 'lw-campaign-link-inspector' ),
		'fieldsLabel'  => __( 'UTM fields of this link', 'lw-campaign-link-inspector' ),
		/* translators: 1: batch number, 2: content items, 3: links, 4: links with findings. */
		'histBar'      => __( 'Batch %1$d (items: %2$d, links: %3$d, with findings: %4$d). Select to read this batch again.', 'lw-campaign-link-inspector' ),
		/* translators: 1: number of batches, 2: content items, 3: links, 4: links with findings. */
		'histSum'      => __( 'Batches read on this page: %1$d (items: %2$d, links: %3$d, with findings: %4$d).', 'lw-campaign-link-inspector' ),
		'histEnd'      => __( 'End of the content list reached.', 'lw-campaign-link-inspector' ),
		'clean'        => __( 'No findings in the content read so far.', 'lw-campaign-link-inspector' ),
		/* translators: 1: number of content items, 2: number of links, 3: number of links with findings. */
		'summary'      => __( 'Scan finished. Content items: %1$d, links: %2$d, with findings: %3$d.', 'lw-campaign-link-inspector' ),
		/* translators: %s: title of the content item. */
		'singleIntro'  => __( 'Checking one content item: %s', 'lw-campaign-link-inspector' ),
		'singleNone'   => __( 'This content item cannot be checked: it does not exist, is in the trash or cannot be edited with this account.', 'lw-campaign-link-inspector' ),
		'singleAll'    => __( 'Scan all content instead', 'lw-campaign-link-inspector' ),
		'csvShown'     => __( 'The CSV file contains the rows that match the current filter.', 'lw-campaign-link-inspector' ),
		/* translators: %s: local time of the scan. */
		'scannedAt'    => __( 'Last read: %s', 'lw-campaign-link-inspector' ),
	);
}

/** Render the admin-only read-only workflow. */
function cpli_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$cpli_facts   = array(
		'lock'     => __( 'Read-only: links are never changed', 'lw-campaign-link-inspector' ),
		'shield'   => __( 'No external requests or tracking', 'lw-campaign-link-inspector' ),
		'database' => __( 'Results are not saved', 'lw-campaign-link-inspector' ),
	);
	$cpli_types   = cpli_post_types();
	$cpli_default = array_intersect( array( 'post', 'page' ), array_keys( $cpli_types ) );
	if ( ! $cpli_default ) {
		$cpli_default = array_slice( array_keys( $cpli_types ), 0, 1 );
	}
	?>
	<div class="wrap cpli-wrap">
		<h1><?php esc_html_e( 'LW Campaign Link Inspector', 'lw-campaign-link-inspector' ); ?></h1>
		<p class="cpli-lead"><?php esc_html_e( 'Find questionable campaign links (UTM parameters) in stored content. Each finding names the content item, the link and a fix; this plugin never changes links.', 'lw-campaign-link-inspector' ); ?></p>
		<ul class="cpli-facts">
			<?php foreach ( $cpli_facts as $cpli_icon => $cpli_fact ) : ?>
				<li><span class="dashicons dashicons-<?php echo esc_attr( $cpli_icon ); ?>" aria-hidden="true"></span><?php echo esc_html( $cpli_fact ); ?></li>
			<?php endforeach; ?>
		</ul>
		<details class="cpli-scope">
			<summary><?php esc_html_e( 'Scope, limits and privacy', 'lw-campaign-link-inspector' ); ?></summary>
			<p><?php esc_html_e( 'Runs on this WordPress installation. No visitor tracking, external URL requests, account or API key. Results are not saved by the plugin.', 'lw-campaign-link-inspector' ); ?></p>
			<p><?php esc_html_e( 'Scope: saved anchor links in the selected content types, optionally including drafts, scheduled and private content that this administrator can edit. Dynamic blocks, shortcodes, menus, reusable block references and page-builder metadata are not rendered or inspected. Content changes during a scan can change the batch order.', 'lw-campaign-link-inspector' ); ?></p>
			<p><?php esc_html_e( 'Each request inspects up to 10 content items. Per item: at most 2 MB of content, 5,000 anchor tags and 100 reported findings. Any incomplete scan is explicitly reported. Query values, credentials and fragments are omitted from report URLs; parameter names, paths, link texts and titles stay visible and can still contain sensitive information.', 'lw-campaign-link-inspector' ); ?></p>
		</details>
		<details class="cpli-scope cpli-checks">
			<summary><?php esc_html_e( 'Checks and how to fix them', 'lw-campaign-link-inspector' ); ?></summary>
			<?php
			$cpli_rules  = CPLI_Inspector::rules();
			$cpli_fixes  = CPLI_Inspector::fixes();
			$cpli_labels = CPLI_Inspector::labels();
			$cpli_groups = array(
				'check'  => __( 'Likely broken', 'lw-campaign-link-inspector' ),
				'review' => __( 'Naming to review', 'lw-campaign-link-inspector' ),
				'hint'   => __( 'Recommendation or scope', 'lw-campaign-link-inspector' ),
			);
			?>
			<dl class="cpli-check-list">
				<?php foreach ( CPLI_Inspector::kinds() as $cpli_code => $cpli_kind ) : ?>
					<dt><span class="cpli-badge is-<?php echo esc_attr( $cpli_kind ); ?>"><?php echo esc_html( $cpli_labels[ $cpli_code ] ); ?></span> <span class="cpli-check-group"><?php echo esc_html( $cpli_groups[ $cpli_kind ] ); ?></span></dt>
					<dd><?php echo esc_html( $cpli_rules[ $cpli_code ] ); ?> <strong><?php esc_html_e( 'Fix:', 'lw-campaign-link-inspector' ); ?></strong> <?php echo esc_html( $cpli_fixes[ $cpli_code ] ); ?></dd>
				<?php endforeach; ?>
			</dl>
		</details>
		<p class="cpli-single" id="cpli-single" hidden><span class="dashicons dashicons-media-document" aria-hidden="true"></span><span id="cpli-single-text"></span></p>
		<fieldset class="cpli-options" id="cpli-options">
			<legend><?php esc_html_e( 'What to scan', 'lw-campaign-link-inspector' ); ?></legend>
			<div class="cpli-types">
				<?php foreach ( $cpli_types as $cpli_type => $cpli_label ) : ?>
					<label><input type="checkbox" name="cpli_types[]" value="<?php echo esc_attr( $cpli_type ); ?>" <?php checked( in_array( $cpli_type, $cpli_default, true ) ); ?>> <?php echo esc_html( $cpli_label ); ?></label>
				<?php endforeach; ?>
			</div>
			<label class="cpli-unpublished"><input type="checkbox" id="cpli-unpublished" checked> <?php esc_html_e( 'Include drafts, pending, scheduled and private content', 'lw-campaign-link-inspector' ); ?></label>
		</fieldset>
		<div class="cpli-actions">
			<button type="button" class="button button-primary" id="cpli-start"><span class="dashicons dashicons-search" aria-hidden="true"></span><span class="cpli-start-text"><?php esc_html_e( 'Scan all content', 'lw-campaign-link-inspector' ); ?></span></button>
			<button type="button" class="button" id="cpli-next" disabled><?php esc_html_e( 'Read next batch', 'lw-campaign-link-inspector' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>
			<button type="button" class="button" id="cpli-stop" hidden><span class="dashicons dashicons-controls-pause" aria-hidden="true"></span><?php esc_html_e( 'Stop', 'lw-campaign-link-inspector' ); ?></button>
			<button type="button" class="button" id="cpli-export" disabled aria-describedby="cpli-export-hint"><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Export findings as CSV', 'lw-campaign-link-inspector' ); ?></button>
			<button type="button" class="button-link cpli-reset" id="cpli-reset" hidden><?php esc_html_e( 'Start over', 'lw-campaign-link-inspector' ); ?></button>
			<span class="spinner" id="cpli-spinner"></span>
		</div>
		<p class="screen-reader-text" id="cpli-export-hint"><?php esc_html_e( 'The CSV file contains the rows that match the current filter.', 'lw-campaign-link-inspector' ); ?></p>
		<div class="cpli-progress" id="cpli-progress" hidden>
			<progress id="cpli-progress-bar" max="100" value="0"></progress>
			<span id="cpli-progress-text"></span>
		</div>
		<div id="cpli-status" class="cpli-status" role="status" aria-live="polite"></div>
		<div class="cpli-empty" id="cpli-empty">
			<svg class="cpli-illu" viewBox="0 0 160 110" width="160" height="110" aria-hidden="true" focusable="false">
				<rect class="cpli-illu-page" x="22" y="8" width="84" height="94" rx="6"/>
				<rect class="cpli-illu-line" x="34" y="24" width="54" height="6" rx="3"/>
				<rect class="cpli-illu-line" x="34" y="38" width="40" height="6" rx="3"/>
				<rect class="cpli-illu-link" x="34" y="52" width="58" height="6" rx="3"/>
				<rect class="cpli-illu-line" x="34" y="66" width="48" height="6" rx="3"/>
				<rect class="cpli-illu-link" x="34" y="80" width="30" height="6" rx="3"/>
				<circle class="cpli-illu-lens" cx="104" cy="58" r="22"/>
				<path class="cpli-illu-handle" d="M120 74 L140 94"/>
				<path class="cpli-illu-check" d="M94 58 l7 7 l13 -14"/>
			</svg>
			<h2><?php esc_html_e( 'No scan yet', 'lw-campaign-link-inspector' ); ?></h2>
			<p><?php esc_html_e( 'Select "Scan all content" to read the selected content ten items at a time until the end of the list. The report lists every link with a finding, the check, a fix and an edit link.', 'lw-campaign-link-inspector' ); ?></p>
		</div>
		<section class="cpli-report" id="cpli-report" hidden aria-labelledby="cpli-report-title">
			<h2 id="cpli-report-title" class="screen-reader-text"><?php esc_html_e( 'Scan report', 'lw-campaign-link-inspector' ); ?></h2>
			<dl class="cpli-tiles" id="cpli-tiles"></dl>
			<p class="cpli-stamp" id="cpli-stamp"></p>
			<div class="cpli-success" id="cpli-success" hidden>
				<svg viewBox="0 0 52 52" width="44" height="44" aria-hidden="true" focusable="false"><circle cx="26" cy="26" r="23"/><path d="M15 27 l8 8 l15 -16"/></svg>
				<p id="cpli-success-text"></p>
			</div>
			<div class="cpli-overview">
			<div class="cpli-ring-card" id="cpli-ring-card" hidden>
				<h3><?php esc_html_e( 'Links read', 'lw-campaign-link-inspector' ); ?></h3>
				<p class="description" id="cpli-ring-help"></p>
				<div class="cpli-ring-body">
					<div class="cpli-ring" id="cpli-ring"></div>
					<ul class="cpli-ring-legend" id="cpli-ring-legend"></ul>
				</div>
			</div>
			<div class="cpli-chart" id="cpli-chart" hidden>
				<h3><?php esc_html_e( 'Findings by check', 'lw-campaign-link-inspector' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Select a check to show only its rows.', 'lw-campaign-link-inspector' ); ?></p>
				<ul class="cpli-bars" id="cpli-bars"></ul>
				<ul class="cpli-legend">
					<li class="is-check"><?php esc_html_e( 'Likely broken', 'lw-campaign-link-inspector' ); ?></li>
					<li class="is-review"><?php esc_html_e( 'Naming to review', 'lw-campaign-link-inspector' ); ?></li>
					<li class="is-hint"><?php esc_html_e( 'Recommendation or scope', 'lw-campaign-link-inspector' ); ?></li>
				</ul>
				<p class="cpli-filter-line" id="cpli-filter-line" hidden><span id="cpli-filter-text"></span> <button type="button" class="button-link" id="cpli-filter-reset"><?php esc_html_e( 'Show all findings', 'lw-campaign-link-inspector' ); ?></button></p>
			</div>
			</div>
			<div class="cpli-history" id="cpli-history" hidden>
				<h3><?php esc_html_e( 'Scan progress', 'lw-campaign-link-inspector' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Each column is one batch of ten content items, colored by findings. Select a column to read that batch again. Nothing is saved; reloading the page starts over.', 'lw-campaign-link-inspector' ); ?></p>
				<ol class="cpli-history-bars" id="cpli-history-bars"></ol>
				<p class="cpli-history-sum" id="cpli-history-sum"></p>
			</div>
			<div class="cpli-tools" id="cpli-tools" hidden>
				<label class="cpli-search">
					<span class="screen-reader-text"><?php esc_html_e( 'Filter the findings by title, link text or address', 'lw-campaign-link-inspector' ); ?></span>
					<span class="dashicons dashicons-filter" aria-hidden="true"></span>
					<input type="search" id="cpli-search" placeholder="<?php esc_attr_e( 'Filter by title, link text or address', 'lw-campaign-link-inspector' ); ?>" aria-describedby="cpli-search-hint" autocomplete="off">
					<kbd aria-hidden="true">/</kbd>
				</label>
				<span class="screen-reader-text" id="cpli-search-hint"><?php esc_html_e( 'Press the slash key to jump to this field.', 'lw-campaign-link-inspector' ); ?></span>
				<div class="cpli-kinds" id="cpli-kinds" role="group" aria-label="<?php esc_attr_e( 'Show findings of one group', 'lw-campaign-link-inspector' ); ?>"></div>
				<label class="cpli-sort"><span><?php esc_html_e( 'Order', 'lw-campaign-link-inspector' ); ?></span>
					<select id="cpli-sort">
						<option value="content"><?php esc_html_e( 'Content order', 'lw-campaign-link-inspector' ); ?></option>
						<option value="serious"><?php esc_html_e( 'Most serious first', 'lw-campaign-link-inspector' ); ?></option>
						<option value="title"><?php esc_html_e( 'Title A–Z', 'lw-campaign-link-inspector' ); ?></option>
					</select>
				</label>
				<p class="cpli-matches" id="cpli-matches" role="status" aria-live="polite"></p>
				<button type="button" class="button-link" id="cpli-tools-reset" hidden><?php esc_html_e( 'Reset filters', 'lw-campaign-link-inspector' ); ?></button>
			</div>
			<div class="cpli-table" id="cpli-table" hidden>
				<table class="widefat striped">
					<caption class="screen-reader-text"><?php esc_html_e( 'Links with findings', 'lw-campaign-link-inspector' ); ?></caption>
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Content', 'lw-campaign-link-inspector' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Link', 'lw-campaign-link-inspector' ); ?></th>
						<th scope="col"><?php esc_html_e( 'URL (query values omitted)', 'lw-campaign-link-inspector' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Finding', 'lw-campaign-link-inspector' ); ?></th>
					</tr></thead>
					<tbody id="cpli-results"></tbody>
				</table>
				<p class="cpli-more"><span id="cpli-shown"></span> <button type="button" class="button" id="cpli-more" hidden><?php esc_html_e( 'Show 100 more rows', 'lw-campaign-link-inspector' ); ?></button></p>
			</div>
		</section>
		<p class="cpli-note"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><?php esc_html_e( 'Interpretation: missing campaign fields are recommendations, internal UTM links need review, and naming differences may be intentional. This tool does not prove attribution, Google Analytics delivery or legal compliance.', 'lw-campaign-link-inspector' ); ?></p>
	</div>
	<?php
}

/** Plain-text title for the report.
 * @param WP_Post $post Content item.
 * @return string Title without markup and entities.
 */
function cpli_title( $post ) {
	return trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES, 'UTF-8' ) );
}

/** Return one bounded batch. Nonces never substitute for permissions. */
function cpli_scan() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Administrator permission required.', 'lw-campaign-link-inspector' ) ), 403 );
	}
	check_ajax_referer( 'cpli_scan', 'nonce' );
	$page = isset( $_POST['batch'] ) && is_string( $_POST['batch'] ) ? absint( wp_unslash( $_POST['batch'] ) ) : 1;
	if ( $page < 1 || $page > 1000000 ) {
		wp_send_json_error( array( 'message' => __( 'Invalid batch number.', 'lw-campaign-link-inspector' ) ), 400 );
	}
	$allowed = cpli_post_types();
	$types   = isset( $_POST['types'] ) && is_string( $_POST['types'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['types'] ) ) ) ) : array( 'post', 'page' );
	$types   = array_values( array_intersect( array_unique( $types ), array_keys( $allowed ) ) );
	if ( ! $types ) {
		wp_send_json_error( array( 'message' => __( 'Select at least one content type.', 'lw-campaign-link-inspector' ) ), 400 );
	}
	$unpublished = ! isset( $_POST['unpublished'] ) || ( is_string( $_POST['unpublished'] ) && '0' !== sanitize_text_field( wp_unslash( $_POST['unpublished'] ) ) );
	$single      = isset( $_POST['post'] ) && is_string( $_POST['post'] ) ? absint( wp_unslash( $_POST['post'] ) ) : 0;
	$args        = array(
		'post_type'              => $types,
		'post_status'            => cpli_statuses( $unpublished ),
		'posts_per_page'         => 11,
		'offset'                 => ( $page - 1 ) * 10,
		'orderby'                => 'ID',
		'order'                  => 'ASC',
		'ignore_sticky_posts'    => true,
		'lang'                   => '',
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	);
	if ( $single ) {
		$args['p']              = $single;
		$args['post_type']      = array_keys( $allowed );
		$args['post_status']    = cpli_statuses( true );
		$args['offset']         = 0;
		$args['posts_per_page'] = 1;
	}
	$query    = new WP_Query( $args );
	$rows     = array();
	$links    = 0;
	$count    = 0;
	$limits   = 0;
	$statuses = array();
	foreach ( array_slice( $query->posts, 0, 10 ) as $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			continue;
		}
		++$count;
		$result  = CPLI_Inspector::content( $post->post_content, home_url( '/' ) );
		$links  += $result['links'];
		$limits += $result['limited'] ? 1 : 0;
		if ( ! isset( $statuses[ $post->post_status ] ) ) {
			$object                         = get_post_status_object( $post->post_status );
			$statuses[ $post->post_status ] = $object ? $object->label : $post->post_status;
		}
		$view = 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ? get_permalink( $post ) : '';
		foreach ( $result['rows'] as $row ) {
			$row['post_id'] = $post->ID;
			$row['title']   = cpli_title( $post );
			$row['type']    = cpli_type_label( $post->post_type );
			$row['status']  = 'publish' === $post->post_status ? '' : $statuses[ $post->post_status ];
			$row['edit']    = (string) get_edit_post_link( $post->ID, 'raw' );
			$row['view']    = $view ? (string) $view : '';
			$rows[]         = $row;
		}
	}
	wp_send_json_success(
		array(
			'batch'   => $page,
			'posts'   => $count,
			'items'   => min( count( $query->posts ), 10 ),
			'total'   => (int) $query->found_posts,
			'links'   => $links,
			'limited' => $limits,
			'more'    => ! $single && count( $query->posts ) > 10,
			'single'  => $single && $query->posts ? cpli_title( $query->posts[0] ) : '',
			'rows'    => $rows,
		)
	);
}
