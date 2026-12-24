<?php defined('ABSPATH') || exit; if (post_password_required()) return; ?>
<section class="comments-area" aria-labelledby="comments-title">
    <h2 id="comments-title">Комментарии</h2>
    <?php if (have_comments()) : ?>
        <ol class="comment-list"><?php wp_list_comments(['style' => 'ol', 'short_ping' => true]); ?></ol>
        <?php the_comments_pagination(); ?>
    <?php endif; ?>
    <?php comment_form(['title_reply' => 'Оставить комментарий', 'title_reply_before' => '<h3 id="reply-title" class="comment-reply-title">', 'title_reply_after' => '</h3>']); ?>
</section>
