<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Form;

defined( 'ABSPATH' ) || exit;

/**
 * Booking form: its fields, the text of its booking button and its look.
 */
final class Form {

	/**
	 * @param list<array<string, mixed>> $fields   Field definitions.
	 * @param array<string, string>      $uiStyles Colors and sizes of the booking widget.
	 */
	public function __construct(
		public readonly ?int $id,
		public readonly string $name,
		public readonly array $fields,
		public readonly string $submitButtonText = '',
		public readonly array $uiStyles = array(),
		public readonly bool $isActive = true,
	) {}

	/**
	 * @param array<string, mixed> $row
	 */
	public static function fromRow( array $row ): self {
		$fields = json_decode( (string) ( $row['fields'] ?? '' ), true );
		$styles = json_decode( (string) ( $row['ui_styles'] ?? '' ), true );

		return new self(
			id:               (int) $row['id'],
			name:             (string) $row['name'],
			fields:           is_array( $fields ) ? $fields : array(),
			submitButtonText: (string) ( $row['submit_button_text'] ?? '' ),
			uiStyles:         is_array( $styles ) ? $styles : array(),
			isActive:         (bool) $row['is_active'],
		);
	}

	/**
	 * Returns a flat array suitable for database insertion/update.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array(
			'name'               => $this->name,
			'fields'             => wp_json_encode( $this->fields ),
			'submit_button_text' => $this->submitButtonText,
			'ui_styles'          => wp_json_encode( $this->uiStyles ),
			'is_active'          => $this->isActive ? 1 : 0,
		);
	}
}
