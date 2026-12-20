<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use ERTAppointment\Domain\Form\Form;
use ERTAppointment\Domain\Form\FormRepository;

/**
 * Public REST endpoints that give the booking widget its form.
 *
 * Routes:
 *  GET /erta/v1/forms/default
 *  GET /erta/v1/forms/{id}
 */
final class FormApiController {

	public function __construct( private readonly FormRepository $repository ) {}

	public function getDefault(): WP_REST_Response|WP_Error {
		return $this->respond( $this->repository->findDefault() );
	}

	public function get( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->repository->findById( (int) $request->get_param( 'id' ) ) );
	}

	private function respond( ?Form $form ): WP_REST_Response|WP_Error {
		if ( $form === null || ! $form->isActive ) {
			return new WP_Error( 'erta_not_found', __( 'Form not found.', 'ert-appointment' ), array( 'status' => 404 ) );
		}

		$data = array(
			'id'                 => $form->id,
			'name'               => $form->name,
			'fields'             => $form->fields,
			'submit_button_text' => $form->submitButtonText,
			'ui_styles'          => (object) $form->uiStyles,
		);

		/**
		 * Filters the public form response.
		 *
		 * @param array<string, mixed> $data   Form response data.
		 * @param int                  $formId Form ID.
		 */
		$filtered = apply_filters( 'erta_form_response', $data, (int) $form->id );

		return new WP_REST_Response( is_array( $filtered ) ? $filtered : $data );
	}
}
