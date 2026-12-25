<?php
/**
 * Points for FluentCommunity: spaces, courses, lessons, posts, comments, likes received, poll votes and follows
 * (FluentCommunity Pro). Each award has a reference naming the site, so the same post ID on two sites is two posts,
 * and undoing (leaving, deleting, unliking, unfollowing) takes back exactly that award.
 *
 * Only FluentCommunity's own actions are used; nothing runs when FluentCommunity is not active (its actions never
 * fire).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FluentCommunity's actions.
 */
final class Points_Community {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'fluent_community/space/joined', array( __CLASS__, 'space_joined' ), 20, 2 );
		add_action( 'fluent_community/space/user_left', array( __CLASS__, 'space_left' ), 20, 2 );
		add_action( 'fluent_community/course/enrolled', array( __CLASS__, 'course_enrolled' ), 20, 2 );
		add_action( 'fluent_community/course/student_left', array( __CLASS__, 'course_left' ), 20, 2 );
		add_action( 'fluent_community/course/lesson_completed', array( __CLASS__, 'lesson_completed' ), 20, 2 );
		add_action( 'fluent_community/course/lesson_marked_incomplete', array( __CLASS__, 'lesson_incomplete' ), 20, 2 );
		add_action( 'fluent_community/course/completed', array( __CLASS__, 'course_completed' ), 20, 2 );
		add_action( 'fluent_community/feed/created', array( __CLASS__, 'post_created' ), 20, 1 );
		add_action( 'fluent_community/feed/deleted', array( __CLASS__, 'post_deleted' ), 20, 1 );
		add_action( 'fluent_community/comment_added', array( __CLASS__, 'comment_added' ), 20, 1 );
		add_action( 'fluent_community/comment_deleted', array( __CLASS__, 'comment_deleted' ), 20, 1 );
		add_action( 'fluent_community/feed/react_added', array( __CLASS__, 'like_added' ), 20, 2 );
		add_action( 'fluent_community/feed/react_removed', array( __CLASS__, 'like_removed' ), 20, 1 );
		add_action( 'fluent_community/feed/cast_survey_vote', array( __CLASS__, 'poll_vote' ), 20, 3 );
		add_action( 'fluent_community/followed_user', array( __CLASS__, 'followed' ), 20, 1 );
		add_action( 'fluent_community/before_unfollowing_user', array( __CLASS__, 'unfollowed' ), 20, 1 );
	}

	/**
	 * A member joined a space.
	 *
	 * @param object|mixed $space   Space.
	 * @param int|mixed    $user_id Member.
	 * @return void
	 */
	public static function space_joined( $space, $user_id ): void {
		Points::earn( 'space_join', (int) $user_id, self::ref( 'space', self::id( $space ), (int) $user_id ) );
	}

	/**
	 * A member left a space (or was removed).
	 *
	 * @param object|mixed $space   Space.
	 * @param int|mixed    $user_id Member.
	 * @return void
	 */
	public static function space_left( $space, $user_id ): void {
		Points::undo( self::ref( 'space', self::id( $space ), (int) $user_id ), null, __( 'Left the space.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A member enrolled in a course.
	 *
	 * @param object|mixed $course  Course.
	 * @param int|mixed    $user_id Member.
	 * @return void
	 */
	public static function course_enrolled( $course, $user_id ): void {
		Points::earn( 'course_enroll', (int) $user_id, self::ref( 'course', self::id( $course ), (int) $user_id ) );
	}

	/**
	 * A member left a course.
	 *
	 * @param object|mixed $course  Course.
	 * @param int|mixed    $user_id Member.
	 * @return void
	 */
	public static function course_left( $course, $user_id ): void {
		Points::undo( self::ref( 'course', self::id( $course ), (int) $user_id ), null, __( 'Left the course.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A member completed a lesson.
	 *
	 * @param object|mixed $lesson  Lesson.
	 * @param int|mixed    $user_id Member.
	 * @return void
	 */
	public static function lesson_completed( $lesson, $user_id ): void {
		Points::earn( 'lesson_complete', (int) $user_id, self::ref( 'lesson', self::id( $lesson ), (int) $user_id ) );
	}

	/**
	 * A member marked a lesson incomplete again.
	 *
	 * @param object|mixed $lesson  Lesson.
	 * @param int|mixed    $user_id Member.
	 * @return void
	 */
	public static function lesson_incomplete( $lesson, $user_id ): void {
		Points::undo( self::ref( 'lesson', self::id( $lesson ), (int) $user_id ), null, __( 'Lesson marked incomplete.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A member completed a course.
	 *
	 * @param object|mixed $course  Course.
	 * @param int|mixed    $user_id Member.
	 * @return void
	 */
	public static function course_completed( $course, $user_id ): void {
		Points::earn( 'course_complete', (int) $user_id, self::ref( 'course-done', self::id( $course ), (int) $user_id ) );
	}

	/**
	 * A post was published (scheduled and pending posts count once they are published).
	 *
	 * @param object|mixed $feed Post.
	 * @return void
	 */
	public static function post_created( $feed ): void {
		if ( 'published' !== self::prop( $feed, 'status', 'published' ) ) {
			return;
		}
		Points::earn( 'post', (int) self::prop( $feed, 'user_id', 0 ), self::ref( 'post', self::id( $feed ) ) );
	}

	/**
	 * A post was deleted.
	 *
	 * @param int|mixed $feed_id Post ID.
	 * @return void
	 */
	public static function post_deleted( $feed_id ): void {
		Points::undo( self::ref( 'post', is_numeric( $feed_id ) ? (int) $feed_id : 0 ), null, __( 'Post deleted.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A comment was added (published ones only).
	 *
	 * @param object|mixed $comment Comment.
	 * @return void
	 */
	public static function comment_added( $comment ): void {
		if ( 'published' !== self::prop( $comment, 'status', 'published' ) ) {
			return;
		}
		Points::earn( 'comment', (int) self::prop( $comment, 'user_id', 0 ), self::ref( 'comment', self::id( $comment ) ) );
	}

	/**
	 * A comment was deleted.
	 *
	 * @param int|mixed $comment_id Comment ID.
	 * @return void
	 */
	public static function comment_deleted( $comment_id ): void {
		Points::undo( self::ref( 'comment', is_numeric( $comment_id ) ? (int) $comment_id : 0 ), null, __( 'Comment deleted.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A post got a like: points for its author, never for liking one's own post.
	 *
	 * @param object|mixed $react Reaction.
	 * @param object|mixed $feed  Post.
	 * @return void
	 */
	public static function like_added( $react, $feed ): void {
		$author = (int) self::prop( $feed, 'user_id', 0 );
		$liker  = (int) self::prop( $react, 'user_id', 0 );
		if ( $author < 1 || $liker < 1 || $author === $liker ) {
			return;
		}
		Points::earn( 'reaction_received', $author, self::ref( 'like', self::id( $feed ), $liker ) );
	}

	/**
	 * The current member removed their like (FluentCommunity passes only the post).
	 *
	 * @param object|mixed $feed Post.
	 * @return void
	 */
	public static function like_removed( $feed ): void {
		$liker = get_current_user_id();
		if ( $liker > 0 ) {
			Points::undo( self::ref( 'like', self::id( $feed ), $liker ), null, __( 'Like removed.', 'flotille-bridge-to-fluent' ) );
		}
	}

	/**
	 * A member voted in a poll.
	 *
	 * @param mixed        $indexes Chosen options.
	 * @param object|mixed $feed    Post with the poll.
	 * @param int|mixed    $user_id Member.
	 * @return void
	 */
	public static function poll_vote( $indexes, $feed, $user_id ): void {
		unset( $indexes );
		Points::earn( 'poll_vote', (int) $user_id, self::ref( 'poll', self::id( $feed ), (int) $user_id ) );
	}

	/**
	 * A member followed another (FluentCommunity Pro).
	 *
	 * @param object|mixed $follow Follow.
	 * @return void
	 */
	public static function followed( $follow ): void {
		$follower = (int) self::prop( $follow, 'follower_id', 0 );
		$followed = (int) self::prop( $follow, 'followed_id', 0 );
		if ( $follower > 0 && $followed > 0 && $follower !== $followed ) {
			Points::earn( 'follow', $follower, self::ref( 'follow', $followed, $follower ) );
		}
	}

	/**
	 * A member is about to unfollow another.
	 *
	 * @param object|mixed $follow Follow.
	 * @return void
	 */
	public static function unfollowed( $follow ): void {
		$follower = (int) self::prop( $follow, 'follower_id', 0 );
		$followed = (int) self::prop( $follow, 'followed_id', 0 );
		Points::undo( self::ref( 'follow', $followed, $follower ), null, __( 'Unfollowed.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A reference: kind, site, then IDs.
	 *
	 * @param string $kind Kind.
	 * @param int    ...$ids IDs.
	 * @return string Empty when an ID is missing.
	 */
	public static function ref( string $kind, int ...$ids ): string {
		foreach ( $ids as $id ) {
			if ( $id < 1 ) {
				return '';
			}
		}
		return implode( '/', array_merge( array( $kind, (string) Points::site() ), array_map( 'strval', $ids ) ) );
	}

	/**
	 * An object's ID.
	 *
	 * @param mixed $item Object.
	 * @return int
	 */
	private static function id( $item ): int {
		$id = self::prop( $item, 'id', 0 );
		return is_numeric( $id ) ? (int) $id : 0;
	}

	/**
	 * A property of one of FluentCommunity's objects (models answer isset() for their attributes).
	 *
	 * @param mixed  $item     Object.
	 * @param string $name     Property.
	 * @param mixed  $fallback Value when missing.
	 * @return mixed
	 */
	public static function prop( $item, string $name, $fallback = null ) {
		return is_object( $item ) && isset( $item->{$name} ) ? $item->{$name} : $fallback;
	}
}
