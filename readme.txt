=== Atlantis Variation Manager ===
Contributors: des1gnjunkie
Tags: woocommerce, variations, bulk edit, product variations, variation images
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bulk edit WooCommerce variations right on the product edit page. Filter by attribute, then set prices and images for every match at once.

== Description ==

No separate screens, no spreadsheets: Atlantis Variation Manager adds a small panel right inside the product editor, in Product data > Variations, so you can bulk edit the variations of the product you are already working on.

Pick one or more attribute values, such as every Oak finish or every Large size, and set the Primary image or the regular price for all matching variations in one step. It is made for shops whose products come in lots of variations, such as furniture in several sizes and finishes, or clothing in many colours, where updating variations one at a time is slow and easy to get wrong.

It works with WordPress and WooCommerce only: no other plugins are needed, and it works with any theme.

= Features =

* Filter variations by individual or combined attribute values.
* Assign a Primary image to multiple variations in one operation.
* Replace Primary variation images while preserving existing secondary gallery images.
* Set the regular price of all visible variations at once, with a warning when a sale price would no longer be lower than the new price.
* Clear success, partial-failure, failure and information notifications.
* Works for Administrators and Shop Managers, subject to WordPress and WooCommerce permissions.
* Translation ready.

= Why I built it =

Hi, I'm Atlantis! I design WordPress and WooCommerce websites for a living, and I love building online shops. What I didn't love was setting up a furniture shop where every product came in several sizes and finishes, and having to open each variation, one by one, just to change an image or a price. After the hundredth click, I thought: there has to be a better way.

So I built one. Atlantis Variation Manager started as a little tool for my own client sites, and it saved me so much time that I wanted to share it. I hope it saves you a few hours (and a bit of sanity) too.

If you have an idea for an improvement, or something isn't working as you'd expect, I'd genuinely love to hear from you in the support forum.

= Pro version =

Atlantis Variation Manager Pro is an optional add-on with bulk gallery images, sale prices with schedules, percentage price changes, reusable size profiles with weights and dimensions, copying variation information between products, bulk delete and undo. The free plugin is fully functional on its own.

== Installation ==

1. Make a backup of your website before installing or updating plugins.
2. In WordPress, go to Plugins > Add New Plugin > Upload Plugin.
3. Select the Atlantis Variation Manager ZIP file and choose Install Now.
4. Activate the plugin.
5. Open a variable product for editing and use the Atlantis Variation Manager controls in the Variations area.

== Frequently Asked Questions ==

= Where do I find the plugin after activating it? =

There is no separate menu item. The tools appear inside the product editor: open any variable product, go to Product data > Variations, and the Atlantis Variation Manager panel is shown above the list of variations. If you are creating a new product, add its attributes and variations first; the panel appears once the product has variations. After activation, the Plugins screen also shows a link to open a variable product.

= Are image changes saved immediately? =

Yes. Images are saved to the matching variations as soon as you apply them, and each one is checked after saving. Bulk price changes are made in the editor only; click Save changes in the Variations panel to save them.

= Is the parent product image changed? =

No. Only the Primary image of the matching variations is changed. The parent product image, prices, stock and attributes are left as they are.

= How many variations are shown at once? =

The Variations panel shows 50 variations per page (WooCommerce's own default is 15). This keeps memory use and the amount of data sent when saving safe on typical hosting.

The filter dropdowns always list every attribute value of the product. On products with more than 50 variations, filtering and bulk pricing work on the page you are viewing, while the image tool updates every matching variation in the whole product.

Sites on stronger hosting can show more variations per page with the `atlantis_variation_manager_variations_per_page` filter. If you raise it and saving starts to fail, your host may need to raise the PHP `max_input_vars` setting. Example:

`add_filter( 'atlantis_variation_manager_variations_per_page', function() { return 100; } );`

= Does it work on a brand-new product? =

Save the product as a variable product with its variations first, then use the image tools.

== Screenshots ==

1. Works right inside the product editor: the Atlantis Variation Manager panel in Product data > Variations, above the list of variations.
2. Filtering variations by one or more attribute values.
3. Applying one image to every matching variation.

== Changelog ==

= 1.2.3 =
* The attribute filters sent when applying an image are now sanitised as soon as they are read, as the WordPress Plugin Check expects. Attribute values are compared in the same sanitised form, so values with special characters still match exactly.

= 1.2.2 =
* After activation, a one-time notice on the Plugins screen explains where to find the plugin (inside the product editor) with a button to open a variable product. It can be dismissed, and it disappears by itself once the panel has been opened.
* Added an "Open a variable product" link to the plugin's row on the Plugins screen.
* Added an uninstall routine that removes the plugin's own settings when it is deleted.

= 1.2.1 =
* A more compact panel: tighter spacing, and the Update prices button sits beside the price field, so there is less scrolling.
* All buttons now share one style, and every field, dropdown and button is the same height.
* Developers: extensions can add tools with AtlantisVM.addTab() and switch the panel to tabs with the atlantis_vm_script_data filter.

= 1.1.9 =
* Variation rows are now refreshed in place after changes made by extensions such as Atlantis Variation Manager Pro, without reloading the page.

= 1.1.8 =
* Clearer error messages when applying an image fails: expired security check, outdated or cached page, a request blocked by a security plugin or firewall, a server error, or a lost connection.

= 1.1.7 =
* Dismissing the Pro note now also checks that the user has permission to manage plugins.

= 1.1.6 =
* Added a small, dismissible note about the Pro version at the bottom of the panel, shown only to administrators and hidden once Pro is installed.
* Added a Pro version link to the plugin's row on the Plugins screen.

= 1.1.5 =
* The Variations panel now shows 50 variations per page instead of 1,000, to avoid memory and saving problems on typical hosting. The number can still be changed with a filter.
* Filter dropdowns now list every attribute value of the product, including values that only appear on other pages of variations.
* On products with more than one page of variations, the status message and bulk pricing confirmation explain which tools work on the current page and which work on the whole product.

= 1.1.4 =
* Added developer hooks and a JavaScript API so that extensions can add tools to the panel and use the same attribute filters.
* After an image is applied, variations are no longer marked as having unsaved changes, because the image has already been saved.
* Internal tidy-up of request validation and variation matching.

= 1.1.3.4 =
* Styles and scripts are now loaded as separate enqueued files.
* All interface text and messages are now translatable.
* Fixed attribute values containing characters such as "<" or repeated spaces being rejected when applying images.
* The standard WooCommerce variation image field is now updated on screen after applying an image, so clicking Save changes no longer restores the old image.
* Filter choices and the selected image are kept when WooCommerce reloads the variations.
* Added a warning when a new regular price is not higher than an existing sale price.
* Image permission now follows WooCommerce: any user who can edit the product and use the Media Library can assign a library image.
* Added the atlantis_variation_manager_variations_per_page filter.
* Removed unused image files from the plugin package.

= 1.1.3.3 =
* Explicitly sanitizes incoming AJAX request values before validation.

= 1.1.3.2 =
* Improved bulk image assignment and verification.
* Improved partial-failure reporting.
* Refreshes successfully updated variation galleries on screen.
* Clarifies successful and failed variation counts.
* Improves notification styling and visibility.

== License ==

This plugin is licensed under the GNU General Public License, version 2 or later (GPL-2.0-or-later). The complete licence text is included in LICENSE.txt.
