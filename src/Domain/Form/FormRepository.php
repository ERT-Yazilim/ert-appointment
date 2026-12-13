<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Form;

defined( 'ABSPATH' ) || exit;

interface FormRepository {

	/**
	 * Returns all forms, the default form first.
	 *
	 * @return list<Form>
	 */
	public function all(): array;

	/**
	 * The form used when a page does not name one: the oldest active form.
	 */
	public function findDefault(): ?Form;

	public function findById( int $id ): ?Form;

	/**
	 * Saves (insert or update) a form and returns it as stored.
	 */
	public function save( Form $form ): Form;

	public function delete( int $id ): bool;
}
