/**
 * Events Calendar block: a live preview with a few options. Written without a build step.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var components = wp.components;
	var blockEditor = wp.blockEditor;

	wp.blocks.registerBlockType( 'eventzura/calendar', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var categories = wp.data.useSelect( function ( select ) {
				return select( 'core' ).getEntityRecords( 'taxonomy', 'eventzura_category', { per_page: 100 } );
			}, [] );
			var options = [ { label: __( 'All categories', 'eventzura' ), value: '' } ].concat(
				( categories || [] ).map( function ( term ) {
					return { label: term.name, value: String( term.id ) };
				} )
			);

			return el(
				'div',
				blockEditor.useBlockProps(),
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Calendar', 'eventzura' ) },
						el( components.SelectControl, {
							label: __( 'View', 'eventzura' ),
							value: attributes.view,
							options: [
								{ label: __( 'Default (from the settings)', 'eventzura' ), value: '' },
								{ label: __( 'Month calendar', 'eventzura' ), value: 'month' },
								{ label: __( 'List of upcoming events', 'eventzura' ), value: 'list' },
							],
							onChange: function ( value ) {
								props.setAttributes( { view: value } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						el( components.SelectControl, {
							label: __( 'Category', 'eventzura' ),
							value: attributes.category,
							options: options,
							onChange: function ( value ) {
								props.setAttributes( { category: value } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						el( components.RangeControl, {
							label: __( 'Events in the list', 'eventzura' ),
							value: attributes.limit,
							min: 1,
							max: 50,
							onChange: function ( value ) {
								props.setAttributes( { limit: value || 10 } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						el( components.ToggleControl, {
							label: __( 'Hide the Month / List switch', 'eventzura' ),
							checked: attributes.hideSwitcher,
							onChange: function ( value ) {
								props.setAttributes( { hideSwitcher: value } );
							},
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				el(
					components.Disabled,
					null,
					el( wp.serverSideRender, { block: 'eventzura/calendar', attributes: attributes } )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
