<?php
/**
 * Plugin Name: Atlantis Variation Manager
 * Description: Bulk edit WooCommerce variations right on the product edit page. Filter by attribute, then set prices and images for every match at once.
 * Version: 1.2.3
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Atlantis
 * Author URI: https://graphicdesignireland.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: atlantis-variation-manager
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ATLANTIS_VM_VERSION', '1.2.3' );
define( 'ATLANTIS_VM_FILE', __FILE__ );
define( 'ATLANTIS_VM_URL', plugin_dir_url( __FILE__ ) );

/**
 * Number of variation rows loaded per page in the WooCommerce product editor.
 *
 * WooCommerce's default is 15. 50 keeps memory use, page size and the
 * number of fields sent when saving (PHP max_input_vars) safe on typical
 * hosting. Sites on stronger hosting can raise it with the
 * `atlantis_variation_manager_variations_per_page` filter.
 */
add_filter( 'woocommerce_admin_meta_boxes_variations_per_page', function( $number ) {
    $per_page = (int) apply_filters( 'atlantis_variation_manager_variations_per_page', 50 );

    return $per_page > 0 ? $per_page : $number;
}, 999 );

/* -------------------------------------------------------------------------
 * Getting started.
 *
 * The plugin has no menu item: it works inside the product editor. After
 * activation a one-time, dismissible notice on the Plugins screen explains
 * where to find it, and the plugin's row on the Plugins screen links to a
 * variable product. The notice also goes away by itself once the panel has
 * been opened on a product.
 * ---------------------------------------------------------------------- */

register_activation_hook( __FILE__, function() {
    update_option( 'atlantis_vm_welcome', 1, false );
} );

register_deactivation_hook( __FILE__, function() {
    delete_option( 'atlantis_vm_welcome' );
} );

/**
 * Where to send people to use the plugin: their most recently edited
 * variable product, or the product list filtered to variable products.
 *
 * @return string
 */
function atlantis_vm_start_url() {
    if ( function_exists( 'wc_get_products' ) ) {
        $ids = wc_get_products( array(
            'type'    => 'variable',
            'limit'   => 1,
            'orderby' => 'modified',
            'order'   => 'DESC',
            'status'  => array( 'publish', 'draft', 'pending', 'private' ),
            'return'  => 'ids',
        ) );

        if ( ! empty( $ids ) && current_user_can( 'edit_post', $ids[0] ) ) {
            $link = get_edit_post_link( $ids[0], 'raw' );
            if ( $link ) {
                return $link;
            }
        }
    }

    return admin_url( 'edit.php?post_type=product&product_type=variable' );
}

/**
 * Welcome notice on the Plugins screen.
 */
add_action( 'admin_notices', function() {
    $screen = get_current_screen();

    if ( ! $screen || 'plugins' !== $screen->id || ! get_option( 'atlantis_vm_welcome' ) || ! current_user_can( 'activate_plugins' ) ) {
        return;
    }

    echo '<div class="notice notice-info is-dismissible atlantis-vm-welcome" data-nonce="' . esc_attr( wp_create_nonce( 'atlantis_vm_dismiss_welcome' ) ) . '">';
    echo '<p><strong>' . esc_html__( 'Atlantis Variation Manager is ready.', 'atlantis-variation-manager' ) . '</strong> ';
    echo esc_html__( 'There is no separate menu item: the tools appear inside the product editor. Open any variable product and go to Product data > Variations. If you are starting a new product, add its variations first; the panel appears once a product has variations.', 'atlantis-variation-manager' ) . '</p>';
    echo '<p><a class="button button-primary" href="' . esc_url( atlantis_vm_start_url() ) . '">' . esc_html__( 'Open a variable product', 'atlantis-variation-manager' ) . '</a></p>';
    echo '</div>';
} );

/**
 * Load the small script that remembers when the welcome notice is closed.
 */
add_action( 'admin_enqueue_scripts', function( $hook ) {
    if ( 'plugins.php' !== $hook || ! get_option( 'atlantis_vm_welcome' ) ) {
        return;
    }
    wp_enqueue_script( 'atlantis-vm-welcome', ATLANTIS_VM_URL . 'assets/js/welcome.js', array( 'jquery' ), ATLANTIS_VM_VERSION, true );
} );

/**
 * Close the welcome notice for good.
 */
add_action( 'wp_ajax_atlantis_vm_dismiss_welcome', function() {
    if ( ! check_ajax_referer( 'atlantis_vm_dismiss_welcome', 'nonce', false ) || ! current_user_can( 'activate_plugins' ) ) {
        wp_send_json_error( null, 403 );
    }
    delete_option( 'atlantis_vm_welcome' );
    wp_send_json_success();
} );

/**
 * Add "Open a variable product" next to Deactivate on the Plugins screen.
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function( $links ) {
    if ( current_user_can( 'edit_products' ) ) {
        array_unshift(
            $links,
            '<a href="' . esc_url( atlantis_vm_start_url() ) . '">' . esc_html__( 'Open a variable product', 'atlantis-variation-manager' ) . '</a>'
        );
    }
    return $links;
} );

/* -------------------------------------------------------------------------
 * Pro information.
 *
 * Kept deliberately small, in line with WordPress.org guideline 11: one
 * dismissible line inside the plugin's own panel on the product edit
 * screen, and a link in the plugin's row on the Plugins screen. Neither is
 * shown once Atlantis Variation Manager Pro is installed.
 * ---------------------------------------------------------------------- */

/**
 * Address of the Pro information page.
 *
 * @return string
 */
function atlantis_vm_pro_url() {
    return (string) apply_filters( 'atlantis_vm_pro_url', 'https://graphicdesignireland.com/plugins/' );
}

/**
 * Is Atlantis Variation Manager Pro installed and loaded?
 *
 * @return bool
 */
function atlantis_vm_pro_active() {
    return defined( 'AVMP_VERSION' );
}

/**
 * Should the current user see the Pro line in the panel?
 *
 * @return bool
 */
function atlantis_vm_show_pro_notice() {
    return ! atlantis_vm_pro_active() &&
        current_user_can( 'activate_plugins' ) &&
        ! get_user_meta( get_current_user_id(), 'atlantis_vm_pro_notice_dismissed', true );
}

/**
 * Add a Pro link to the plugin's row on the Plugins screen.
 */
add_filter( 'plugin_row_meta', function( $links, $file ) {
    if ( plugin_basename( ATLANTIS_VM_FILE ) === $file && ! atlantis_vm_pro_active() ) {
        $links[] = '<a href="' . esc_url( atlantis_vm_pro_url() ) . '" target="_blank" rel="noopener noreferrer">' .
            esc_html__( 'Pro version', 'atlantis-variation-manager' ) . '</a>';
    }
    return $links;
}, 10, 2 );

/**
 * Remember that the user dismissed the Pro line.
 */
add_action( 'wp_ajax_atlantis_vm_dismiss_pro_notice', function() {
    check_ajax_referer( 'atlantis_vm_dismiss_pro_notice', 'nonce' );

    // Only users who are shown the note (see atlantis_vm_show_pro_notice())
    // may dismiss it.
    if ( ! current_user_can( 'activate_plugins' ) ) {
        wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'atlantis-variation-manager' ) ), 403 );
    }

    update_user_meta( get_current_user_id(), 'atlantis_vm_pro_notice_dismissed', 1 );
    wp_send_json_success();
} );

/**
 * Is the current admin screen a product edit screen?
 *
 * @param string $hook Current admin page hook.
 * @return bool
 */
function atlantis_vm_is_product_screen( $hook ) {
    if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
        return false;
    }

    $screen = get_current_screen();

    return $screen && 'product' === $screen->post_type;
}

/**
 * Enqueue the Media Library, styles and scripts on product edit screens.
 */
add_action( 'admin_enqueue_scripts', function( $hook ) {
    if ( ! atlantis_vm_is_product_screen( $hook ) ) {
        return;
    }

    global $post;

    if ( ! $post || 'product' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
        return;
    }

    // They have found the panel, so the welcome notice is no longer needed.
    if ( get_option( 'atlantis_vm_welcome' ) ) {
        delete_option( 'atlantis_vm_welcome' );
    }

    wp_enqueue_media();

    wp_enqueue_style(
        'atlantis-variation-manager',
        ATLANTIS_VM_URL . 'assets/css/admin.css',
        array(),
        ATLANTIS_VM_VERSION
    );

    wp_enqueue_script(
        'atlantis-variation-manager',
        ATLANTIS_VM_URL . 'assets/js/admin.js',
        array( 'jquery' ),
        ATLANTIS_VM_VERSION,
        true
    );

    $script_data = array(
        'productId' => (int) $post->ID,
        'attributes' => atlantis_vm_variation_attributes_for_script( $post->ID ),
        'proNotice'  => atlantis_vm_show_pro_notice(),
        'proUrl'     => atlantis_vm_pro_url(),
        'proNonce'   => wp_create_nonce( 'atlantis_vm_dismiss_pro_notice' ),
        // Extensions with several tools set this to true to use tabs.
        'tabs'       => false,
        'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
        'nonce'     => wp_create_nonce( 'atlantis_vm_apply_image' ),
        'i18n'      => array(
            /* translators: %s: attribute label, e.g. Colour. */
            'allValues'          => __( 'All %s values', 'atlantis-variation-manager' ),
            'toolsLabel'         => __( 'Variation tools', 'atlantis-variation-manager' ),
            'filtersHeading'     => __( 'Variation filters', 'atlantis-variation-manager' ),
            'filtersDescription' => __( 'Show only variations matching your selected attributes.', 'atlantis-variation-manager' ),
            'showAll'            => __( 'Show all variations', 'atlantis-variation-manager' ),
            'pricingHeading'     => __( 'Bulk pricing', 'atlantis-variation-manager' ),
            'newRegularPrice'    => __( 'New regular price', 'atlantis-variation-manager' ),
            'enterPrice'         => __( 'Enter price', 'atlantis-variation-manager' ),
            'updatePrices'       => __( 'Update prices', 'atlantis-variation-manager' ),
            'imagesHeading'      => __( 'Variation images', 'atlantis-variation-manager' ),
            'chooseOrChange'     => __( 'Choose or change variation image', 'atlantis-variation-manager' ),
            'noImageSelected'    => __( 'No image selected', 'atlantis-variation-manager' ),
            'chooseFromLibrary'  => __( 'Choose an image from your Media Library.', 'atlantis-variation-manager' ),
            'chooseImageButton'  => __( 'Choose image from Media Library', 'atlantis-variation-manager' ),
            'applyImageButton'   => __( 'Apply image to selected variations', 'atlantis-variation-manager' ),
            'applyingImage'      => __( 'Applying image...', 'atlantis-variation-manager' ),
            'imageNote'          => __( 'Choose one or more attribute values above to apply the image to matching variations. Leave all filters set to All to update every variation in this product. The selected image replaces the Primary image and existing secondary gallery images are preserved. The parent product image, prices, stock and attributes are not changed.', 'atlantis-variation-manager' ),
            'showingAllInitial'  => __( 'Showing all variations. Choose a specific attribute value to filter.', 'atlantis-variation-manager' ),
            /* translators: 1: number of visible variations, 2: total number of loaded variations. */
            'showingCount'       => __( 'Showing %1$s of %2$s loaded variations.', 'atlantis-variation-manager' ),
            /* translators: 1: number of visible variations, 2: variations on this page, 3: total variations of the product. */
            'showingCountPaged'  => __( 'Showing %1$s of the %2$s variations on this page (%3$s in total). Filters and bulk pricing work on this page; the image tool updates every matching variation in the product.', 'atlantis-variation-manager' ),
            'invalidPrice'       => __( 'Please enter a valid regular price.', 'atlantis-variation-manager' ),
            'noMatching'         => __( 'No matching variations found.', 'atlantis-variation-manager' ),
            /* translators: 1: number of variations, 2: new price. */
            'confirmPrice'       => __( 'Update the regular price for %1$s visible variation(s) to %2$s?', 'atlantis-variation-manager' ),
            /* translators: %s: total number of variations of the product. */
            'pricePageOnly'      => __( 'This product has %s variations across several pages. Only the variations on this page are updated; repeat on the other pages if needed.', 'atlantis-variation-manager' ),
            /* translators: %s: number of variations. */
            'salePriceWarning'   => __( '%s of these variation(s) have a sale price equal to or higher than the new regular price. WooCommerce will not show those sale prices correctly until you adjust them.', 'atlantis-variation-manager' ),
            /* translators: %s: number of variations. */
            'pricesChanged'      => __( '%s regular prices changed in the editor. Click Save changes in the Variations panel to save them.', 'atlantis-variation-manager' ),
            'priceFieldsMissing' => __( 'Could not find the regular price fields.', 'atlantis-variation-manager' ),
            'mediaTitle'         => __( 'Choose variation image', 'atlantis-variation-manager' ),
            'mediaButton'        => __( 'Use this image', 'atlantis-variation-manager' ),
            'imageSelectedLabel' => __( 'Image selected', 'atlantis-variation-manager' ),
            'readyToApply'       => __( 'Ready to apply to the matching variations.', 'atlantis-variation-manager' ),
            'imageSelected'      => __( 'Image selected. Choose one or more attribute values above, or leave all set to All, then apply it.', 'atlantis-variation-manager' ),
            'chooseImageFirst'   => __( 'Please choose an image first.', 'atlantis-variation-manager' ),
            'allVariations'      => __( 'ALL variations in this product', 'atlantis-variation-manager' ),
            /* translators: %s: list of attribute filters, e.g. Colour = Black AND Size = Large. */
            'matchingVariations' => __( 'variations matching %s', 'atlantis-variation-manager' ),
            'and'                => __( ' AND ', 'atlantis-variation-manager' ),
            /* translators: %s: description of the target variations. */
            'confirmImage'       => __( 'Apply this image to %s? The Primary image will be replaced. Existing secondary gallery images will be preserved. The parent product image will not be changed.', 'atlantis-variation-manager' ),
            'updatingImages'     => __( 'Updating matching variation images...', 'atlantis-variation-manager' ),
            'imageFailed'        => __( 'The image could not be applied.', 'atlantis-variation-manager' ),
            'imageFailedRetry'   => __( 'The image could not be applied. Please try again.', 'atlantis-variation-manager' ),
            'reloadFailed'       => __( 'The changes were saved, but the variation list could not be refreshed. Reload the page to see them.', 'atlantis-variation-manager' ),
            'errorNonce'         => __( 'The security check has expired. Please reload the page and try again.', 'atlantis-variation-manager' ),
            'errorUnknownAction' => __( 'WordPress did not recognise the request. Please make sure the plugin is up to date, clear any page or browser cache, and reload the page.', 'atlantis-variation-manager' ),
            'errorBlocked'       => __( 'The request was blocked by the server (error 403). A security plugin or firewall may be blocking it.', 'atlantis-variation-manager' ),
            'errorServer'        => __( 'The server reported an error (error 500). Please check the PHP error log. Some variations may already have been updated.', 'atlantis-variation-manager' ),
            'errorConnection'    => __( 'The connection to the server was lost. Please check your connection and try again.', 'atlantis-variation-manager' ),
            /* translators: %s: HTTP status code. */
            'errorStatus'        => __( 'The image could not be applied (error %s). Please try again.', 'atlantis-variation-manager' ),
            'galleriesUpdated'   => __( 'Variation images updated on screen.', 'atlantis-variation-manager' ),
            'partialUpdated'     => __( 'Successful variation images updated on screen.', 'atlantis-variation-manager' ),
            'oneImage'           => __( '1 image', 'atlantis-variation-manager' ),
            /* translators: %s: number of images. */
            'manyImages'         => __( '%s images', 'atlantis-variation-manager' ),
            'primary'            => __( 'Primary', 'atlantis-variation-manager' ),
            'replace'            => __( 'Replace', 'atlantis-variation-manager' ),
            'removeImage'        => __( 'Remove image', 'atlantis-variation-manager' ),
            /* translators: %s: attachment ID. */
            'showGalleryImage'   => __( 'Show gallery image %s', 'atlantis-variation-manager' ),
            'addVariationImages' => __( 'Add variation images', 'atlantis-variation-manager' ),
            'proNoticeText'      => __( 'Need more? Pro adds bulk gallery images, sale schedules, percentage price changes, size profiles, copying between products, bulk delete and undo.', 'atlantis-variation-manager' ),
            'proNoticeLink'      => __( 'See Atlantis Variation Manager Pro', 'atlantis-variation-manager' ),
            'dismiss'            => __( 'Dismiss', 'atlantis-variation-manager' ),
        ),
    );

    /**
     * Filters the data passed to the admin script (window.atlantisVM).
     *
     * @param array   $script_data Script data.
     * @param WP_Post $post        Product being edited.
     */
    wp_localize_script( 'atlantis-variation-manager', 'atlantisVM', apply_filters( 'atlantis_vm_script_data', $script_data, $post ) );

    /**
     * Fires after the plugin's admin assets are enqueued on a product screen.
     * Extensions should enqueue their assets here with a dependency on the
     * 'atlantis-variation-manager' script.
     *
     * @param WP_Post $post Product being edited.
     */
    do_action( 'atlantis_vm_enqueue_assets', $post );
} );

/**
 * The product's variation attributes and all their values, for the filter
 * dropdowns. Built on the server so that every value is listed even when
 * the editor only shows one page of variations.
 *
 * @param int $product_id Product ID.
 * @return array List of { key, label, options: [ [value, label], ... ] }.
 */
function atlantis_vm_variation_attributes_for_script( $product_id ) {
    $product = wc_get_product( $product_id );

    if ( ! $product || ! $product->is_type( 'variable' ) ) {
        return array();
    }

    $list = array();

    foreach ( $product->get_attributes() as $attribute ) {
        if ( ! $attribute->get_variation() ) {
            continue;
        }

        $name    = $attribute->get_name();
        $options = array();

        if ( $attribute->is_taxonomy() ) {
            $terms = wc_get_product_terms( $product_id, $name, array( 'fields' => 'all' ) );
            foreach ( $terms as $term ) {
                $options[] = array( $term->slug, $term->name );
            }
        } else {
            foreach ( $attribute->get_options() as $option ) {
                $options[] = array( (string) $option, (string) $option );
            }
        }

        $list[] = array(
            'key'     => sanitize_title( $name ),
            'label'   => wc_attribute_label( $name, $product ),
            'options' => $options,
        );
    }

    return $list;
}

/* -------------------------------------------------------------------------
 * Shared request helpers.
 *
 * These are used by the plugin's own AJAX handler and are available to
 * extensions (such as Atlantis Variation Manager Pro) so that every tool
 * selects variations in exactly the same way.
 * ---------------------------------------------------------------------- */

/**
 * Create a plugin error with an HTTP status.
 *
 * @param string $message Error message.
 * @param int    $status  HTTP status code.
 * @return WP_Error
 */
function atlantis_vm_error( $message, $status = 400 ) {
    return new WP_Error( 'atlantis_vm_error', $message, array( 'status' => (int) $status ) );
}

/**
 * Send a WP_Error as a JSON error response and stop.
 *
 * @param WP_Error $error Error.
 * @param array    $extra Extra response data.
 */
function atlantis_vm_send_error( $error, $extra = array() ) {
    $data   = $error->get_error_data();
    $status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;

    wp_send_json_error( array_merge( array( 'message' => $error->get_error_message() ), $extra ), $status );
}

/**
 * Read a strictly formatted positive integer ID from $_POST.
 *
 * @param string $key Request key.
 * @return int ID, or 0 when missing or malformed.
 */
function atlantis_vm_request_id( $key ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce first.
    if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
        return 0;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce first.
    $value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );

    return 1 === preg_match( '/^[1-9][0-9]{0,9}$/D', $value ) ? (int) $value : 0;
}

/**
 * Load a variable product the current user may edit.
 *
 * @param int $product_id Product ID.
 * @return WC_Product_Variable|WP_Error
 */
function atlantis_vm_get_editable_product( $product_id ) {
    if ( ! $product_id ) {
        return atlantis_vm_error( __( 'The request contains invalid product information.', 'atlantis-variation-manager' ) );
    }

    if ( ! current_user_can( 'edit_post', $product_id ) ) {
        return atlantis_vm_error( __( 'You do not have permission to edit this product.', 'atlantis-variation-manager' ), 403 );
    }

    $product = wc_get_product( $product_id );

    if ( ! $product || ! $product->is_type( 'variable' ) || (int) $product->get_id() !== (int) $product_id ) {
        return atlantis_vm_error( __( 'The selected product is not a valid variable product. If you have just created it, save the product first.', 'atlantis-variation-manager' ) );
    }

    return $product;
}

/**
 * Read and validate the attribute filters from the request.
 *
 * Expects $_POST['filters'] (a JSON object of attribute => value) and
 * $_POST['apply_to_all'] ('1' or '0').
 *
 * @return array|WP_Error Array with 'filters' and 'apply_to_all' keys.
 */
function atlantis_vm_read_request_filters() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Callers verify the nonce first.
    $raw_apply_all = isset( $_POST['apply_to_all'] ) && is_string( $_POST['apply_to_all'] )
        ? sanitize_text_field( wp_unslash( $_POST['apply_to_all'] ) )
        : null;
    // The filters arrive as a JSON string. It is sanitised here like any
    // other text; attribute values are then compared with the product's own
    // values sanitised the same way (see atlantis_vm_get_matching_variations()),
    // so values such as "<10mm" still match exactly.
    $raw_filters = isset( $_POST['filters'] ) && is_string( $_POST['filters'] )
        ? sanitize_text_field( wp_unslash( $_POST['filters'] ) )
        : null;
    // phpcs:enable

    if ( ! in_array( $raw_apply_all, array( '0', '1' ), true ) || ! is_string( $raw_filters ) ) {
        return atlantis_vm_error( __( 'The request contains invalid filter information.', 'atlantis-variation-manager' ) );
    }

    $apply_to_all = '1' === $raw_apply_all;

    if ( strlen( $raw_filters ) > 10000 ) {
        return atlantis_vm_error( __( 'The attribute filter information is too large. Please reset the filters and try again.', 'atlantis-variation-manager' ) );
    }

    $decoded = json_decode( $raw_filters );

    if ( JSON_ERROR_NONE !== json_last_error() || ! is_object( $decoded ) ) {
        return atlantis_vm_error( __( 'The attribute filters could not be read. Please reset the filters and try again.', 'atlantis-variation-manager' ) );
    }

    $decoded = get_object_vars( $decoded );

    if ( count( $decoded ) > 20 ) {
        return atlantis_vm_error( __( 'Too many attribute filters were submitted.', 'atlantis-variation-manager' ) );
    }

    $filters = array();
    foreach ( $decoded as $key => $value ) {
        if ( ! is_string( $key ) || ! is_string( $value ) ) {
            return atlantis_vm_error( __( 'One or more attribute filters contain invalid values.', 'atlantis-variation-manager' ) );
        }

        $raw_key    = preg_replace( '/^attribute_/', '', $key );
        $normal_key = sanitize_title( $raw_key );
        $value      = wp_check_invalid_utf8( $value );

        // Values are only ever compared against the product's real attribute
        // values; they are never stored or output unescaped.
        if ( '' === $normal_key || '' === trim( $value ) ||
            strlen( $raw_key ) > 200 || strlen( $value ) > 200 ||
            1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ||
            isset( $filters[ $normal_key ] ) ) {
            return atlantis_vm_error( __( 'One or more attribute filters are empty, duplicated or invalid.', 'atlantis-variation-manager' ) );
        }

        $filters[ $normal_key ] = $value;
    }

    if ( ( ! $apply_to_all && empty( $filters ) ) || ( $apply_to_all && ! empty( $filters ) ) ) {
        return atlantis_vm_error( __( 'Missing or conflicting attribute filter information.', 'atlantis-variation-manager' ) );
    }

    return array(
        'filters'      => $filters,
        'apply_to_all' => $apply_to_all,
    );
}

/**
 * Normalise a variation attribute key ("attribute_pa_colour" => "pa_colour").
 *
 * @param string $key Attribute key.
 * @return string
 */
function atlantis_vm_normalise_attribute_key( $key ) {
    return sanitize_title( preg_replace( '/^attribute_/', '', (string) $key ) );
}

/**
 * Return the variations of a product that match the given filters.
 *
 * Raw attribute values are the authority; a slug alias is accepted only
 * when it identifies exactly one raw value for that attribute.
 *
 * @param WC_Product_Variable $product      Variable product.
 * @param array               $filters      Normalised attribute key => value.
 * @param bool                $apply_to_all Match every variation.
 * @return WC_Product_Variation[]|WP_Error Non-empty list, or an error.
 */
function atlantis_vm_get_matching_variations( $product, $filters, $apply_to_all ) {
    $product_id    = (int) $product->get_id();
    $variations    = array();
    $attribute_map = array();

    foreach ( $product->get_children() as $child_id ) {
        $child = wc_get_product( $child_id );

        if ( ! $child || ! $child->is_type( 'variation' ) || (int) $child->get_parent_id() !== $product_id ) {
            continue;
        }

        $variations[] = $child;

        foreach ( $child->get_attributes() as $attribute_key => $attribute_value ) {
            $raw_attribute_key = preg_replace( '/^attribute_/', '', (string) $attribute_key );
            $normal_key        = sanitize_title( $raw_attribute_key );
            $raw_value         = (string) $attribute_value;

            if ( '' === $normal_key || '' === $raw_value ) {
                continue;
            }

            if ( ! isset( $attribute_map[ $normal_key ] ) ) {
                $attribute_map[ $normal_key ] = array(
                    'keys'   => array(),
                    'values' => array(),
                    'clean'  => array(),
                    'slugs'  => array(),
                );
            }

            $attribute_map[ $normal_key ]['keys'][ $raw_attribute_key ] = true;
            $attribute_map[ $normal_key ]['values'][ $raw_value ]       = true;

            // The same value as it arrives from the browser after
            // sanitize_text_field(), mapped back to the real value.
            $attribute_map[ $normal_key ]['clean'][ sanitize_text_field( $raw_value ) ][ $raw_value ] = true;

            $slug = sanitize_title( $raw_value );
            if ( '' !== $slug ) {
                $attribute_map[ $normal_key ]['slugs'][ $slug ][ $raw_value ] = true;
            }
        }
    }

    if ( $apply_to_all ) {
        if ( empty( $variations ) ) {
            return atlantis_vm_error( __( 'This product has no variations.', 'atlantis-variation-manager' ), 404 );
        }
        return $variations;
    }

    $unique_slug = static function( $key, $slug ) use ( $attribute_map ) {
        return isset( $attribute_map[ $key ]['slugs'][ $slug ] ) && 1 === count( $attribute_map[ $key ]['slugs'][ $slug ] );
    };
    $unique_clean = static function( $key, $clean ) use ( $attribute_map ) {
        return isset( $attribute_map[ $key ]['clean'][ $clean ] ) && 1 === count( $attribute_map[ $key ]['clean'][ $clean ] );
    };

    foreach ( $filters as $filter_key => $filter_value ) {
        if ( ! isset( $attribute_map[ $filter_key ] ) || count( $attribute_map[ $filter_key ]['keys'] ) !== 1 ) {
            return atlantis_vm_error( __( 'An attribute name does not uniquely belong to this product. Please refresh the product editor and try again.', 'atlantis-variation-manager' ) );
        }

        if ( ! isset( $attribute_map[ $filter_key ]['values'][ $filter_value ] ) &&
            ! $unique_clean( $filter_key, $filter_value ) &&
            ! $unique_slug( $filter_key, sanitize_title( $filter_value ) ) ) {
            return atlantis_vm_error( __( 'An attribute value does not uniquely belong to this product. Please refresh the product editor and try again.', 'atlantis-variation-manager' ) );
        }
    }

    $matching = array();

    foreach ( $variations as $variation ) {
        $attributes = array();
        foreach ( $variation->get_attributes() as $key => $value ) {
            $attributes[ atlantis_vm_normalise_attribute_key( $key ) ] = (string) $value;
        }

        $matches = true;
        foreach ( $filters as $filter_key => $filter_value ) {
            if ( ! isset( $attributes[ $filter_key ] ) ) {
                $matches = false;
                break;
            }

            $found = $attributes[ $filter_key ];
            $same  = $found === $filter_value;

            if ( ! $same && '' !== $found ) {
                $same = sanitize_text_field( $found ) === $filter_value && $unique_clean( $filter_key, $filter_value );
            }

            if ( ! $same && '' !== $found ) {
                $filter_slug = sanitize_title( $filter_value );
                $same        = sanitize_title( $found ) === $filter_slug && $unique_slug( $filter_key, $filter_slug );
            }

            if ( ! $same ) {
                $matches = false;
                break;
            }
        }

        if ( $matches ) {
            $matching[] = $variation;
        }
    }

    if ( empty( $matching ) ) {
        return atlantis_vm_error( __( 'No variations matched the selected attribute filters. Check the selected values and try again.', 'atlantis-variation-manager' ), 404 );
    }

    return $matching;
}

/**
 * Clear caches for a product after its variations have been changed.
 *
 * @param int $product_id Product ID.
 */
function atlantis_vm_refresh_product( $product_id ) {
    if ( class_exists( 'WC_Product_Variable' ) ) {
        WC_Product_Variable::sync( $product_id );
    }
    if ( function_exists( 'wc_delete_product_transients' ) ) {
        wc_delete_product_transients( $product_id );
    }
}

/**
 * Build the ordered image list (Primary first, then gallery) the editor
 * shows for a variation.
 *
 * @param WC_Product_Variation $variation Variation.
 * @return array
 */
function atlantis_vm_variation_display_images( $variation ) {
    $ids = array();

    $primary = absint( $variation->get_image_id( 'edit' ) );
    if ( $primary ) {
        $ids[] = $primary;
    }
    foreach ( (array) $variation->get_gallery_image_ids( 'edit' ) as $gallery_id ) {
        $gallery_id = absint( $gallery_id );
        if ( $gallery_id && ! in_array( $gallery_id, $ids, true ) ) {
            $ids[] = $gallery_id;
        }
    }

    $images = array();
    foreach ( $ids as $id ) {
        $images[] = array(
            'id'    => $id,
            'full'  => wp_get_attachment_image_url( $id, 'woocommerce_single' ) ?: wp_get_attachment_image_url( $id, 'full' ),
            'thumb' => wp_get_attachment_image_url( $id, 'thumbnail' ) ?: wp_get_attachment_image_url( $id, 'full' ),
            'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
        );
    }

    return $images;
}

/* -------------------------------------------------------------------------
 * AJAX: apply the selected image to all variations matching the chosen
 * attribute values (or to every variation of the product).
 * ---------------------------------------------------------------------- */
add_action( 'wp_ajax_atlantis_vm_apply_image', function() {
    // Answer a failed security check with a readable JSON message instead
    // of WordPress's bare "-1".
    if ( ! check_ajax_referer( 'atlantis_vm_apply_image', 'nonce', false ) ) {
        atlantis_vm_send_error( atlantis_vm_error( __( 'The security check has expired. Please reload the page and try again.', 'atlantis-variation-manager' ), 403 ) );
    }

    $product_id = atlantis_vm_request_id( 'product_id' );
    $image_id   = atlantis_vm_request_id( 'image_id' );

    if ( ! $image_id ) {
        atlantis_vm_send_error( atlantis_vm_error( __( 'The request contains invalid image information.', 'atlantis-variation-manager' ) ) );
    }

    $request = atlantis_vm_read_request_filters();
    if ( is_wp_error( $request ) ) {
        atlantis_vm_send_error( $request );
    }

    $product = atlantis_vm_get_editable_product( $product_id );
    if ( is_wp_error( $product ) ) {
        atlantis_vm_send_error( $product );
    }

    $image = get_post( $image_id );

    if ( ! $image || 'attachment' !== $image->post_type || ! wp_attachment_is_image( $image_id ) ) {
        atlantis_vm_send_error( atlantis_vm_error( __( 'Please select a valid image from the Media Library.', 'atlantis-variation-manager' ) ) );
    }

    // Match WooCommerce's own behaviour: anyone who can edit the product and
    // use the Media Library may assign any library image to a variation.
    if ( ! current_user_can( 'upload_files' ) ) {
        atlantis_vm_send_error( atlantis_vm_error( __( 'You do not have permission to use the Media Library.', 'atlantis-variation-manager' ), 403 ) );
    }

    $filters      = $request['filters'];
    $apply_to_all = $request['apply_to_all'];
    $variations   = atlantis_vm_get_matching_variations( $product, $filters, $apply_to_all );

    if ( is_wp_error( $variations ) ) {
        atlantis_vm_send_error( $variations );
    }

    /**
     * Fires before an image is applied to a set of variations.
     *
     * @param int                    $product_id Product ID.
     * @param WC_Product_Variation[] $variations Variations about to change.
     * @param int                    $image_id   Attachment ID being applied.
     */
    do_action( 'atlantis_vm_before_apply_image', $product_id, $variations, $image_id );

    $matching_ids       = array();
    $failed_ids         = array();
    $updated_variations = array();

    foreach ( $variations as $variation ) {
        $variation_id = $variation->get_id();

        // WooCommerce stores the variation's featured image and its
        // additional gallery images separately. get_gallery_image_ids()
        // contains ONLY the secondary images.
        try {
            $existing_secondary_ids = array_values(
                array_filter(
                    array_map( 'absint', (array) $variation->get_gallery_image_ids( 'edit' ) )
                )
            );

            // If the selected image is already a secondary image, remove
            // that duplicate from the secondary list as it becomes Primary.
            $updated_secondary_ids = array_values(
                array_filter(
                    $existing_secondary_ids,
                    function( $existing_image_id ) use ( $image_id ) {
                        return absint( $existing_image_id ) !== absint( $image_id );
                    }
                )
            );

            $variation->set_image_id( $image_id );
            if ( $updated_secondary_ids !== $existing_secondary_ids ) {
                $variation->set_gallery_image_ids( $updated_secondary_ids );
            }
            $variation->save();

            clean_post_cache( $variation_id );
            wp_cache_delete( $variation_id, 'post_meta' );
            if ( function_exists( 'wc_delete_product_transients' ) ) {
                wc_delete_product_transients( $variation_id );
            }

            // Verify the featured image and the secondary gallery separately.
            $saved               = wc_get_product( $variation_id );
            $is_saved            = $saved && $saved->is_type( 'variation' );
            $saved_image_id      = $is_saved ? absint( $saved->get_image_id( 'edit' ) ) : 0;
            $saved_secondary_ids = $is_saved
                ? array_values( array_map( 'absint', (array) $saved->get_gallery_image_ids( 'edit' ) ) )
                : array();

            if ( $image_id === $saved_image_id && $updated_secondary_ids === $saved_secondary_ids ) {
                $matching_ids[]       = $variation_id;
                $updated_variations[] = array(
                    'id'     => absint( $variation_id ),
                    'images' => atlantis_vm_variation_display_images( $saved ),
                );
            } else {
                $failed_ids[] = $variation_id;
            }
        } catch ( Throwable $error ) {
            $failed_ids[] = $variation_id;
        }
    }

    if ( function_exists( 'wc_delete_product_transients' ) ) {
        wc_delete_product_transients( $product_id );
    }

    /**
     * Fires after an image has been applied to a set of variations.
     *
     * @param int   $product_id   Product ID.
     * @param int[] $matching_ids Variation IDs saved and verified.
     * @param int[] $failed_ids   Variation IDs that could not be verified.
     * @param int   $image_id     Attachment ID applied.
     */
    do_action( 'atlantis_vm_after_apply_image', $product_id, $matching_ids, $failed_ids, $image_id );

    if ( ! empty( $failed_ids ) ) {
        wp_send_json_error( array(
            'message'    => sprintf(
                /* translators: 1: number of failed variations, 2: number of saved variations, 3: comma-separated variation IDs. */
                __( 'The image could not be verified on %1$d variation(s). %2$d variation(s) were successfully saved before the failure. Some changes may already have been made. Failed variation IDs: %3$s. Please check these variations before continuing.', 'atlantis-variation-manager' ),
                count( $failed_ids ),
                count( $matching_ids ),
                implode( ', ', $failed_ids )
            ),
            'updated'    => count( $matching_ids ),
            'failed'     => $failed_ids,
            'variations' => $updated_variations,
        ), 500 );
    }

    wp_send_json_success( array(
        'message'    => $apply_to_all
            ? sprintf(
                /* translators: %d: number of variations. */
                __( 'Image saved and verified on %d variation(s).', 'atlantis-variation-manager' ),
                count( $matching_ids )
            )
            : sprintf(
                /* translators: 1: number of variations, 2: comma-separated attribute values. */
                __( 'Image saved and verified on %1$d variation(s) matching %2$s.', 'atlantis-variation-manager' ),
                count( $matching_ids ),
                implode( ', ', array_map( 'sanitize_text_field', array_values( $filters ) ) )
            ),
        'updated'    => count( $matching_ids ),
        'variations' => $updated_variations,
    ) );
} );
