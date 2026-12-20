<?php

declare(strict_types=1);

namespace ERTAppointment\Core;

defined( 'ABSPATH' ) || exit;

use ERTAppointment\Domain\Form\Form;
use ERTAppointment\Domain\Form\FormRepository;

/**
 * Registers Gutenberg blocks for ERT Appointment.
 */
final class Blocks {

	public function __construct(
		private readonly Assets $assets,
		private readonly Shortcodes $shortcodes,
		private readonly FormRepository $forms
	) {}

	public function register(): void {
		$this->registerEditorAssets();
		add_action( 'enqueue_block_editor_assets', array( $this, 'passFormsToEditor' ) );

		register_block_type(
			'ert-appointment/booking',
			array(
				'api_version'     => 3,
				'editor_script'   => 'erta-booking-block',
				'render_callback' => array( $this, 'renderBookingBlock' ),
				'attributes'      => array(
					'formId' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public function renderBookingBlock( array $attributes ): string {
		$this->assets->enqueueFrontendForced();

		$shortcodeAttributes = array();

		$formId = isset( $attributes['formId'] ) ? (int) $attributes['formId'] : 0;
		if ( $formId > 0 ) {
			$shortcodeAttributes['form'] = (string) $formId;
		}

		return $this->shortcodes->renderBookingWidget( $shortcodeAttributes );
	}

	private function registerEditorAssets(): void {
		wp_register_script(
			'erta-booking-block',
			ERTA_URL . 'assets/js/blocks/booking-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			ERTA_VERSION,
			true
		);

		wp_set_script_translations( 'erta-booking-block', 'ert-appointment' );
	}

	/**
	 * Gives the block its form list; the query runs in the editor only.
	 */
	public function passFormsToEditor(): void {
		wp_localize_script(
			'erta-booking-block',
			'ertaBookingBlockData',
			array(
				'forms' => $this->getRegisteredForms(),
			)
		);
	}

	/**
	 * @return list<array{id: int, name: string}>
	 */
	private function getRegisteredForms(): array {
		return array_map(
			static fn( Form $form ): array => array(
				'id'   => (int) $form->id,
				'name' => $form->name,
			),
			$this->forms->all()
		);
	}
}
