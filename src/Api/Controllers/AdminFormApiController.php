<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;
use ERTAppointment\Domain\Form\Form;
use ERTAppointment\Domain\Form\FormRepository;

/**
 * Admin REST endpoints for dynamic form management.
 *
 * Routes:
 *  GET    /erta/v1/admin/forms
 *  POST   /erta/v1/admin/forms
 *  PUT    /erta/v1/admin/forms/{id}
 *  DELETE /erta/v1/admin/forms/{id}
 */
final class AdminFormApiController {

	// Field types the form builder supports.
	private const ALLOWED_FIELD_TYPES = array(
		'text',
		'email',
		'tel',
		'number',
		'date',
		'textarea',
		'select',
		'checkbox',
		'calendar',
	);

	// Colors and sizes of the booking widget that a form can set.
	private const UI_STYLE_KEYS = array(
		'primary_color',
		'panel_background',
		'panel_radius',
		'button_radius',
		'input_radius',
		'title_font_size',
		'body_font_size',
		'slot_border_width',
		'slot_border_color',
	);

	public function __construct(
		private readonly FormRepository $forms
	) {}

	// ── List ──────────────────────────────────────────────────────────────

	public function index( WP_REST_Request $request ): WP_REST_Response {
		$default = $this->forms->findDefault();

		return new WP_REST_Response(
			array_map( fn( Form $form ): array => $this->format( $form, $default?->id ), $this->forms->all() )
		);
	}

	// ── Create / update ───────────────────────────────────────────────────

	public function create( WP_REST_Request $request ): WP_REST_Response {
		return $this->store( $request, null );
	}

	public function update( WP_REST_Request $request ): WP_REST_Response {
		$existing = $this->forms->findById( (int) $request->get_param( 'id' ) );

		return $existing === null ? $this->notFound() : $this->store( $request, $existing );
	}

	private function store( WP_REST_Request $request, ?Form $existing ): WP_REST_Response {
		$data   = $this->extractFields( $request );
		$errors = $this->validate( $data );

		if ( $errors ) {
			return new WP_REST_Response( array( 'error' => implode( ' ', $errors ) ), 422 );
		}

		$form = $this->forms->save(
			new Form(
				id:               $existing?->id,
				name:             $data['name'],
				fields:           $data['fields'],
				submitButtonText: $data['submit_button_text'],
				uiStyles:         $data['ui_styles'],
				isActive:         $existing === null || $existing->isActive,
			)
		);

		/**
		 * Fires after a form is saved.
		 *
		 * @param int                  $formId Form ID.
		 * @param array<string, mixed> $data   Sanitized form data (after erta_admin_form_data).
		 */
		do_action( 'erta_admin_form_saved', (int) $form->id, $data );

		return new WP_REST_Response(
			$this->format( $form, $this->forms->findDefault()?->id ),
			$existing === null ? 201 : 200
		);
	}

	// ── Delete ────────────────────────────────────────────────────────────

	public function delete( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );

		if ( $this->forms->findById( $id ) === null ) {
			return $this->notFound();
		}

		$this->forms->delete( $id );

		/**
		 * Fires after a form is deleted.
		 *
		 * @param int $formId Form ID.
		 */
		do_action( 'erta_admin_form_deleted', $id );

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	// ── Helpers ───────────────────────────────────────────────────────────

	/**
	 * @return array{name: string, fields: list<array<string, mixed>>, submit_button_text: string, ui_styles: array<string, string>}
	 */
	private function extractFields( WP_REST_Request $request ): array {
		$rawFields = $request->get_param( 'fields' );

		$data = array(
			'name'               => sanitize_text_field( (string) ( $request->get_param( 'name' ) ?? '' ) ),
			'fields'             => is_array( $rawFields ) ? $this->sanitizeFields( $rawFields ) : array(),
			'submit_button_text' => sanitize_text_field( (string) ( $request->get_param( 'submit_button_text' ) ?? '' ) ),
			'ui_styles'          => $this->sanitizeUiStyles( $request->get_param( 'ui_styles' ) ),
		);

		/**
		 * Filters the sanitized form data before validation and saving. An
		 * add-on may add its own sanitized keys and store them on
		 * erta_admin_form_saved.
		 *
		 * @param array<string, mixed> $data    Sanitized form data.
		 * @param WP_REST_Request      $request Current request.
		 */
		$filtered = apply_filters( 'erta_admin_form_data', $data, $request );

		return is_array( $filtered ) ? array_merge( $data, $filtered ) : $data;
	}

	/**
	 * @param array<string, mixed> $data
	 * @return list<string>
	 */
	private function validate( array $data ): array {
		$errors = array();

		if ( $data['name'] === '' ) {
			$errors[] = __( 'Form name is required.', 'ert-appointment' );
		}

		if ( empty( $data['fields'] ) ) {
			$errors[] = __( 'At least one field is required.', 'ert-appointment' );
		}

		// Must have exactly one calendar placeholder.
		$calendarCount = count( array_filter( $data['fields'], static fn( $f ): bool => ( $f['type'] ?? '' ) === 'calendar' ) );
		if ( $calendarCount === 0 ) {
			$errors[] = __( 'The form must contain a date and time field.', 'ert-appointment' );
		} elseif ( $calendarCount > 1 ) {
			$errors[] = __( 'The form can have only one date and time field.', 'ert-appointment' );
		}

		return $errors;
	}

	/**
	 * Sanitizes a fields array coming from the form builder.
	 * Strips unknown keys and ensures each field has the minimum required attributes.
	 */
	private function sanitizeFields( array $rawFields ): array {
		$sanitized = array();

		foreach ( $rawFields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$type = sanitize_key( $field['type'] ?? 'text' );
			if ( ! in_array( $type, self::ALLOWED_FIELD_TYPES, true ) ) {
				continue;
			}

			$clean = array(
				'id'       => sanitize_key( $field['id'] ?? 'field_' . uniqid() ),
				'type'     => $type,
				'label'    => sanitize_text_field( $field['label'] ?? '' ),
				'required' => (bool) ( $field['required'] ?? false ),
				'system'   => (bool) ( $field['system'] ?? false ),
			);

			if ( ! empty( $field['placeholder'] ) ) {
				$clean['placeholder'] = sanitize_text_field( $field['placeholder'] );
			}

			if ( ! empty( $field['help'] ) ) {
				$clean['help'] = sanitize_text_field( $field['help'] );
			}

			// For select: sanitize options array.
			if ( $type === 'select' && ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
				$clean['options'] = array_values(
					array_map(
						fn( $opt ) => array(
							'label' => sanitize_text_field( $opt['label'] ?? '' ),
							'value' => sanitize_key( $opt['value'] ?? '' ),
						),
						$field['options']
					)
				);
			}

			$sanitized[] = $clean;
		}

		return $sanitized;
	}

	/**
	 * @param mixed $styles
	 * @return array<string, string>
	 */
	private function sanitizeUiStyles( mixed $styles ): array {
		if ( ! is_array( $styles ) ) {
			return array();
		}

		$sanitized = array();
		foreach ( self::UI_STYLE_KEYS as $key ) {
			$value = is_scalar( $styles[ $key ] ?? null ) ? sanitize_text_field( (string) $styles[ $key ] ) : '';
			// The values become CSS custom properties: a hex color, or a length such as 8px or 1.2rem.
			if ( preg_match( '/^(#[0-9a-f]{3,8}|\d{1,4}(\.\d{1,3})?(px|rem|em|%)?)$/i', $value ) === 1 ) {
				$sanitized[ $key ] = $value;
			}
		}

		return $sanitized;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function format( Form $form, ?int $defaultId ): array {
		$row = array(
			'id'                 => $form->id,
			'name'               => $form->name,
			'fields'             => $form->fields,
			'submit_button_text' => $form->submitButtonText,
			'ui_styles'          => (object) $form->uiStyles,
			'is_active'          => $form->isActive,
			'is_default'         => $form->id === $defaultId,
		);

		/**
		 * Filters a form returned by the admin form endpoints.
		 *
		 * @param array<string, mixed> $row Form data.
		 */
		$filtered = apply_filters( 'erta_admin_form_row', $row );

		return is_array( $filtered ) ? $filtered : $row;
	}

	private function notFound(): WP_REST_Response {
		return new WP_REST_Response( array( 'error' => __( 'Form not found.', 'ert-appointment' ) ), 404 );
	}
}
