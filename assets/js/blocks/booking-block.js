( function () {
	const { registerBlockType } = wp.blocks;
	const { __ } = wp.i18n;
	const { createElement: el, Fragment } = wp.element;
	const blockEditor = wp.blockEditor || wp.editor;
	const { InspectorControls, useBlockProps } = blockEditor;
	const { PanelBody, SelectControl } = wp.components;

	const forms = Array.isArray( window.ertaBookingBlockData?.forms )
		? window.ertaBookingBlockData.forms
		: [];

	const formOptions = [
		{ label: __( 'Default form', 'ert-appointment' ), value: 0 },
		...forms.map( ( form ) => ( {
			label: `#${ form.id } — ${ form.name }`,
			value: Number( form.id ) || 0,
		} ) ),
	];

	registerBlockType( 'ert-appointment/booking', {
		apiVersion: 2,
		title: __( 'ERT Appointment Booking', 'ert-appointment' ),
		description: __( 'Embed the ERT booking form and optionally choose a saved form.', 'ert-appointment' ),
		icon: 'calendar-alt',
		category: 'widgets',
		supports: {
			html: false,
		},
		attributes: {
			formId: {
				type: 'number',
				default: 0,
			},
		},
		edit: ( { attributes, setAttributes } ) => {
			const { formId } = attributes;
			const blockProps = useBlockProps( {
				className: 'erta-booking-block-preview',
			} );

			const selectedForm = forms.find( ( form ) => Number( form.id ) === Number( formId ) );
			const previewText = selectedForm
				? __( 'Selected form:', 'ert-appointment' ) + ' ' + selectedForm.name
				: __( 'Selected form: default form.', 'ert-appointment' );

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Booking Block Settings', 'ert-appointment' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'Form', 'ert-appointment' ),
							value: Number( formId ) || 0,
							options: formOptions,
							onChange: ( value ) => setAttributes( { formId: Number( value ) || 0 } ),
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( 'strong', null, __( 'ERT Appointment Booking', 'ert-appointment' ) ),
					el( 'p', null, previewText )
				)
			);
		},
		save: () => null,
	} );
}() );
