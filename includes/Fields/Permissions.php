<?php
/**
 * Capability checks for field values.
 *
 * @package WPCMB
 */

declare( strict_types=1 );

namespace WPCMB\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Decides who may read and write an object's field values.
 *
 * One place, because three callers now need the same answer — the edit
 * screens, the front-end forms and the REST routes — and a capability check
 * that exists in three places is a capability check that will eventually
 * disagree with itself.
 *
 * Values inherit the permissions of the object they belong to. A field on a
 * post is readable by whoever may read that post and writable by whoever may
 * edit it; the plugin never invents a looser rule of its own.
 */
final class Permissions {

	/**
	 * Whether the current user may read an object's values.
	 *
	 * @param ObjectRef $ref       Object reference.
	 * @param bool      $rendering Whether a template is printing the value. The post being rendered may then belong to a
	 *                             post type with no pages of its own: the template already shows that post to everyone.
	 */
	public static function can_read( ObjectRef $ref, bool $rendering = false ): bool {
		if ( ! $ref->is_valid() ) {
			return false;
		}

		$allowed = match ( $ref->type ) {
			ObjectRef::POST    => self::can_read_post( (int) $ref->id, $rendering && get_the_ID() === (int) $ref->id ),
			ObjectRef::TERM    => self::can_read_term( (int) $ref->id ),
			ObjectRef::USER    => current_user_can( 'list_users' ) || get_current_user_id() === (int) $ref->id,
			ObjectRef::COMMENT => self::can_read_comment( (int) $ref->id ),
			ObjectRef::OPTION  => current_user_can( 'manage_options' ),
			default            => false,
		};

		/**
		 * Filters whether the current user may read an object's field values.
		 *
		 * @since 1.0.0
		 *
		 * @param bool      $allowed Whether reading is allowed.
		 * @param ObjectRef $ref     Object reference.
		 */
		return (bool) apply_filters( 'wpcmb/permissions/read', $allowed, $ref );
	}

	/**
	 * Whether the current user may write an object's values.
	 *
	 * @param ObjectRef $ref Object reference.
	 */
	public static function can_edit( ObjectRef $ref ): bool {
		if ( ! $ref->is_valid() ) {
			return false;
		}

		$allowed = match ( $ref->type ) {
			ObjectRef::POST    => current_user_can( 'edit_post', (int) $ref->id ),
			// A meta capability, so it resolves to the taxonomy's own.
			ObjectRef::TERM    => current_user_can( 'edit_term', (int) $ref->id ),
			ObjectRef::USER    => current_user_can( 'edit_user', (int) $ref->id ),
			ObjectRef::COMMENT => current_user_can( 'edit_comment', (int) $ref->id ),
			ObjectRef::OPTION  => current_user_can( 'manage_options' ),
			default            => false,
		};

		/**
		 * Filters whether the current user may write an object's field values.
		 *
		 * @since 1.0.0
		 *
		 * @param bool      $allowed Whether writing is allowed.
		 * @param ObjectRef $ref     Object reference.
		 */
		return (bool) apply_filters( 'wpcmb/permissions/edit', $allowed, $ref );
	}

	/**
	 * Whether a post's values are readable.
	 *
	 * A published post is public, so its values are too, unless visitors
	 * cannot see the post itself: it asks for a password they have not given,
	 * or its post type is not viewable on the site. Being published says
	 * nothing about either, and then the values are only for whoever may edit
	 * the post. Any other status needs the capability to read that post.
	 *
	 * @param int  $post_id   Post id.
	 * @param bool $on_screen Whether a template is rendering this very post.
	 */
	private static function can_read_post( int $post_id, bool $on_screen = false ): bool {
		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		if ( post_password_required( $post ) || ( ! $on_screen && ! is_post_type_viewable( $post->post_type ) ) ) {
			return current_user_can( 'edit_post', $post_id );
		}

		return 'publish' === $post->post_status || current_user_can( 'read_post', $post_id );
	}

	/**
	 * Whether a term's values are readable.
	 *
	 * A term on a public taxonomy is public content, like a published post, so
	 * its field values are readable by anybody. A taxonomy that is not public
	 * is the opposite: it exists to hold things the site does not show, and its
	 * terms were readable by anyone at all until this check existed — including
	 * over REST, where a term id is all it took.
	 *
	 * The capability is the taxonomy's own `assign_terms`, which is the lowest
	 * bar for having business with that taxonomy, and the same test core's own
	 * term endpoints apply before serving a non-public one.
	 *
	 * @param int $term_id Term id.
	 */
	private static function can_read_term( int $term_id ): bool {
		$term = get_term( $term_id );

		if ( ! $term instanceof \WP_Term ) {
			return false;
		}

		$taxonomy = get_taxonomy( $term->taxonomy );

		if ( ! $taxonomy instanceof \WP_Taxonomy ) {
			return false;
		}

		if ( $taxonomy->public ) {
			return true;
		}

		return current_user_can( $taxonomy->cap->assign_terms );
	}

	/**
	 * Whether a comment's values are readable.
	 *
	 * An approved comment is as public as the post it is on, and no more.
	 *
	 * @param int $comment_id Comment id.
	 */
	private static function can_read_comment( int $comment_id ): bool {
		$comment = get_comment( $comment_id );

		if ( ! $comment instanceof \WP_Comment ) {
			return false;
		}

		return current_user_can( 'moderate_comments' )
			|| ( '1' === $comment->comment_approved && self::can_read_post( (int) $comment->comment_post_ID ) );
	}
}
