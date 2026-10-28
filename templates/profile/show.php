<div class="container store narrow">
    <article class="card info-page__card">
        <?= \Sam\Core\View::partial('profile_card', ['person' => $person, 'vipLevel' => $vipLevel, 'characters' => $characters, 'me' => $me, 'seenAgo' => $seenAgo, 'gameAgo' => $gameAgo, 'badges' => $badges]) ?>
    </article>
</div>
