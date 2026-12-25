<div class="max-w-2xl mx-auto py-12 px-4">
    <header class="text-center mb-10">
        <div class="text-6xl mb-4">🎁</div>
        <h1 class="text-4xl font-black text-slate-900 tracking-tight">Mes cadeaux à offrir</h1>
        <p class="text-slate-500 mt-3 text-sm leading-snug max-w-md mx-auto">
            Les cadeaux que tu as réservés, sur toutes les listes.
            <strong class="text-slate-700">Wishi ne commande rien&nbsp;:</strong> c'est à toi de les acheter.
        </p>
    </header>

    <?php if ($linkInvalid): ?>
        <div class="mb-8 rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900">
            Ce lien a expiré ou ne contient plus aucun cadeau réservé. Tu peux en recevoir un nouveau avec ton email, en bas de la page.
        </div>
    <?php endif; ?>

    <?php if ($withdrawn): ?>
        <section class="mb-8 rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900">
            <h2 class="font-bold mb-1">⚠️ Des changements sur tes cadeaux</h2>
            <p class="leading-snug mb-4">Si tu ne les as pas encore achetés, parles-en d'abord à la famille.</p>
            <ul class="space-y-3">
                <?php foreach ($withdrawn as $gift): ?>
                    <li class="flex items-center gap-3 rounded-2xl bg-white p-3 border border-slate-100">
                        <div class="flex-1 min-w-0">
                            <p class="font-bold text-slate-800 leading-tight"><?= htmlspecialchars($gift['title']) ?></p>
                            <p class="text-xs text-slate-500 mt-1 leading-snug">
                                Pour <?= htmlspecialchars((string)$gift['owner_name']) ?>&nbsp;:
                                <?= $gift['reason'] === \App\Utils\WithdrawnGifts::RESET
                                    ? "ta réservation a été annulée, quelqu'un d'autre peut maintenant le prendre."
                                    : "ce cadeau n'est plus sur la liste." ?>
                            </p>
                        </div>
                        <button type="button" @click="dismissWithdrawn(<?= (int)$gift['id'] ?>)"
                                class="shrink-0 px-3 py-2 rounded-xl bg-white border border-slate-200 text-slate-500 text-xs font-bold hover:border-emerald-300 hover:text-emerald-600 transition-colors">J'ai compris</button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if (empty($groups) && $archivedCount > 0): ?>
        <div class="bg-white rounded-3xl p-10 shadow-sm border border-slate-100 text-center mb-8">
            <div class="text-5xl mb-4">🎉</div>
            <h2 class="text-xl font-bold text-slate-800 mb-2">Tout est offert&nbsp;!</h2>
            <p class="text-slate-500 text-sm leading-snug">Plus aucun cadeau à acheter. Tes cadeaux déjà offerts sont gardés plus bas, dans l'archive.</p>
        </div>
    <?php elseif (empty($groups)): ?>
        <div class="bg-white rounded-3xl p-10 shadow-sm border border-slate-100 text-center mb-8">
            <h2 class="text-xl font-bold text-slate-800 mb-2">Aucun cadeau pour l'instant</h2>
            <p class="text-slate-500 text-sm leading-snug">Tu n'as rien réservé depuis ce téléphone ou cet ordinateur. Sur une liste, appuie sur <strong>«&nbsp;Je réserve ce cadeau&nbsp;»</strong>&nbsp;: il apparaîtra ici.</p>
        </div>
    <?php else: ?>
        <div class="space-y-10 mb-10">
            <?php foreach ($groups as $group): $c = $group['color']; ?>
                <section>
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <h2 class="flex items-center gap-3 text-xl font-black text-slate-900">
                            <span class="text-3xl"><?= htmlspecialchars($group['emoji']) ?></span>
                            <span>Pour <span class="text-<?= $c ?>-600"><?= htmlspecialchars($group['name']) ?></span></span>
                        </h2>
                        <?php if (count($group['items']) > 1): ?>
                            <button type="button"
                                    @click="setGiven(<?= htmlspecialchars(json_encode(array_map(fn($g) => (int)$g['id'], $group['items'])), ENT_QUOTES, 'UTF-8') ?>, true, <?= htmlspecialchars(json_encode('Tous les cadeaux pour ' . $group['name'] . " ont été offerts ?\n\nIls passeront dans l'archive « Déjà offerts », en bas de la page."), ENT_QUOTES, 'UTF-8') ?>)"
                                    class="shrink-0 px-3 py-2 rounded-xl bg-white border border-slate-200 text-slate-500 text-xs font-bold hover:border-emerald-300 hover:text-emerald-600 transition-colors">
                                ✓ Tout est offert
                            </button>
                        <?php endif; ?>
                    </div>
                    <ul class="space-y-3">
                        <?php foreach ($group['items'] as $gift): ?>
                            <li class="bg-white rounded-2xl p-4 shadow-sm border border-slate-100">
                                <div class="flex gap-4">
                                    <img src="<?= htmlspecialchars($gift['image_url'] ?: '/assets/img/wishi-placeholder.png') ?>" alt=""
                                         class="w-20 h-20 shrink-0 rounded-xl object-cover bg-slate-50 border border-slate-100">
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-slate-800 leading-tight"><?= htmlspecialchars($gift['title']) ?></p>
                                        <?php $priceHtml = \App\Utils\FormatUtils::formatDualPrice($gift['price'], $gift['currency'], $gift['price_eur']); ?>
                                        <?php if ($priceHtml !== ''): ?>
                                            <p class="font-black text-slate-900 mt-1"><?= $priceHtml ?></p>
                                        <?php endif; ?>
                                        <a href="<?= htmlspecialchars($gift['list_url']) ?>" class="inline-block mt-1 text-xs font-bold text-slate-400 hover:text-<?= $c ?>-600">
                                            Liste «&nbsp;<?= htmlspecialchars($gift['list_name']) ?>&nbsp;»
                                        </a>
                                    </div>
                                </div>
                                <div class="flex gap-2 mt-4">
                                    <?php if ($gift['url']): ?>
                                        <a href="<?= htmlspecialchars($gift['url']) ?>" target="_blank" rel="noreferrer noopener"
                                           class="flex-[2] py-3 bg-<?= $c ?>-600 text-white rounded-xl font-bold text-sm text-center hover:brightness-110 transition-all">
                                            🛒 Voir sur <?= htmlspecialchars(\App\Utils\UrlUtils::getDomainLabel($gift['url'])) ?>
                                        </a>
                                    <?php endif; ?>
                                    <button type="button" @click="setGiven([<?= (int)$gift['id'] ?>], true, null)"
                                            class="flex-1 py-3 bg-emerald-50 text-emerald-700 rounded-xl font-bold text-sm hover:bg-emerald-100 transition-colors">
                                        ✓ Offert
                                    </button>
                                    <button type="button" @click="cancelGift(<?= (int)$gift['id'] ?>, <?= htmlspecialchars(json_encode($gift['title']), ENT_QUOTES, 'UTF-8') ?>)"
                                            class="flex-1 py-3 bg-slate-50 text-slate-500 rounded-xl font-bold text-sm hover:bg-red-50 hover:text-red-600 transition-colors">
                                        Annuler
                                    </button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($archivedCount > 0): ?>
        <details class="group mb-10 bg-white/60 rounded-3xl border border-slate-200">
            <summary class="flex items-center justify-between gap-3 px-6 py-4 cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                <span class="font-black text-slate-500">📦 Déjà offerts <span class="font-bold text-slate-400">(<?= $archivedCount ?>)</span></span>
                <svg class="w-5 h-5 shrink-0 text-slate-400 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="3" d="M19 9l-7 7-7-7"/></svg>
            </summary>
            <div class="px-6 pb-6 space-y-6">
                <?php foreach ($archivedGroups as $group): ?>
                    <section>
                        <h3 class="flex items-center gap-2 text-sm font-black text-slate-500 mb-2">
                            <span class="text-xl grayscale"><?= htmlspecialchars($group['emoji']) ?></span>
                            Pour <?= htmlspecialchars($group['name']) ?>
                        </h3>
                        <ul class="space-y-2">
                            <?php foreach ($group['items'] as $gift): ?>
                                <li class="flex items-center gap-3 rounded-2xl bg-white p-3 border border-slate-100 opacity-70">
                                    <img src="<?= htmlspecialchars($gift['image_url'] ?: '/assets/img/wishi-placeholder.png') ?>" alt=""
                                         class="w-12 h-12 shrink-0 rounded-lg object-cover bg-slate-50 grayscale">
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-slate-600 text-sm leading-tight truncate"><?= htmlspecialchars($gift['title']) ?></p>
                                        <p class="text-[11px] text-slate-400">
                                            Liste «&nbsp;<?= htmlspecialchars($gift['list_name']) ?>&nbsp;»
                                            <?php if (!empty($gift['list_archived_at'])): ?> · liste clôturée<?php endif; ?>
                                        </p>
                                    </div>
                                    <?php if (!empty($gift['given_at']) && empty($gift['list_archived_at'])): ?>
                                        <button type="button" @click="setGiven([<?= (int)$gift['id'] ?>], false, null)" title="Remettre dans les cadeaux à offrir"
                                                class="shrink-0 px-3 py-2 rounded-xl text-[11px] font-bold text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition-colors">
                                            ↩︎ Pas encore offert
                                        </button>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endif; ?>

    <?php if (!empty($groups)): ?>
        <?php if ($myGiftsLink): ?>
            <section class="bg-white rounded-3xl p-6 shadow-sm border border-slate-100 mb-8">
                <h2 class="font-black text-slate-900 mb-1">📲 Sur un autre téléphone ou ordinateur</h2>
                <p class="text-sm text-slate-600 leading-snug mb-4">Envoie-toi ce lien (par SMS, email ou WhatsApp). En l'ouvrant ailleurs, tu retrouveras cette page. Garde-le pour toi&nbsp;: il permet d'annuler tes réservations.</p>
                <button type="button" @click="wishiShareLink(<?= htmlspecialchars(json_encode($myGiftsLink), ENT_QUOTES, 'UTF-8') ?>)"
                        class="w-full py-3 rounded-xl bg-slate-900 text-white font-bold text-sm hover:bg-slate-700 transition-colors">
                    📤 M'envoyer ce lien
                </button>
            </section>
        <?php endif; ?>
    <?php endif; ?>

    <section class="bg-white rounded-3xl p-6 shadow-sm border border-slate-100">
        <h2 class="font-black text-slate-900 mb-1">Tu as réservé ailleurs&nbsp;?</h2>
        <p class="text-sm text-slate-600 leading-snug mb-4">Si tu avais donné ton email en réservant, tape-le ici&nbsp;: tu recevras un lien à ouvrir sur cet appareil.</p>
        <form x-show="!linkSent" class="flex flex-col sm:flex-row gap-2" @submit.prevent="findByEmail()">
            <input type="email" x-model="email" placeholder="toi@email.com" autocomplete="email" aria-label="Ton email"
                   class="flex-1 min-w-0 px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 outline-none focus:border-indigo-500 focus:bg-white font-bold transition-all">
            <button type="submit" :disabled="searching" class="px-6 py-3 bg-indigo-600 text-white rounded-xl font-bold text-sm hover:brightness-110 transition-all disabled:opacity-60">Recevoir le lien</button>
        </form>
        <p x-show="linkSent" x-cloak class="text-sm font-bold text-slate-700 leading-snug">📬 Si des cadeaux ont été réservés avec cet email, un lien vient de partir. Regarde aussi dans les indésirables. Rien reçu&nbsp;? Demande à Elodie ou JC.</p>
        <p x-show="emailMessage" x-text="emailMessage" class="text-sm font-bold text-red-600 mt-3"></p>
    </section>
</div>
