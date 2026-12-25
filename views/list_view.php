<?php
    // Un cadeau marque « offert » par le donateur a ete remis : plus de surprise a proteger,
    // on le range dans « Deja offerts » en bas, meme en mode Surprise.
    $givenItems = array_values(array_filter($items, fn($i) => !empty($i['given_at'])));
    $activeItems = array_values(array_filter($items, fn($i) => empty($i['given_at'])));
    // Jamais dans le code de la page : la surprise y serait lisible, et donor_token donne
    // acces a tous les cadeaux du donateur.
    $donorFields = array_flip(['is_taken', 'taken_by', 'donor_email', 'donor_token', 'given_at']);
?>
<div class="max-w-5xl mx-auto py-10 px-4">
    
    <header class="mb-10 flex flex-col md:flex-row justify-between items-center gap-6">
        <div class="flex items-center gap-4">
            <a href="universe.php?id=<?= (int)$list['profile_id'] ?>" class="p-2 bg-white border border-slate-200 text-slate-400 rounded-xl hover:text-<?= $color ?>-600 hover:border-<?= $color ?>-200 transition-all shadow-sm group" title="Retour à l'Univers">
                <svg class="w-5 h-5 transform group-hover:-translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 15l-3-3m0 0l3-3m-3 3h8M3 12a9 9 0 1118 0 9 9 0 01-18 0z"/>
                </svg>
            </a>
            
            <div class="flex flex-col">
                <h1 class="text-2xl font-black text-slate-900 tracking-tight italic">
                    <?= htmlspecialchars($list['name']) ?>
                </h1>
                <p class="text-slate-400 text-[9px] font-bold uppercase tracking-widest">🔐 Admin : <?= htmlspecialchars($ownerName) ?></p>
            </div>
        </div>
        
        <div class="flex gap-3">
            <button @click="settingsModalOpen = true" class="p-2.5 rounded-xl bg-white border border-slate-200 text-slate-400 hover:text-<?= $color ?>-600 hover:border-<?= $color ?>-200 transition-all shadow-sm">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </button>
            <button x-show="aiEnabled && aiItems.length" x-cloak @click="openBulk()" title="Rédiger les descriptions de tous les cadeaux avec l’IA"
                    class="px-4 py-2.5 rounded-xl font-bold text-slate-600 bg-white border border-slate-200 hover:text-<?= $color ?>-600 hover:border-<?= $color ?>-200 transition-all flex items-center gap-2 shadow-sm text-sm">
                ✨ <span class="hidden sm:inline">Descriptions IA</span>
            </button>
            <button @click="shareModalOpen = true" class="px-4 py-2.5 rounded-xl font-bold text-<?= $color ?>-600 bg-white border border-<?= $color ?>-200 hover:bg-<?= $color ?>-50 transition-all flex items-center gap-2 shadow-sm text-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                Partager
            </button>
            <a href="index.php?list=<?= (int)$list['id'] ?>" class="px-4 py-2.5 rounded-xl font-bold text-white bg-slate-900 hover:bg-slate-800 transition-all flex items-center gap-2 shadow-sm text-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                Ajouter
            </a>
        </div>
    </header>

    <?php if ($isArchived): ?>
        <div class="mb-8 rounded-2xl bg-slate-100 border border-slate-200 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <p class="text-sm text-slate-600 leading-snug">
                <strong class="text-slate-800">📦 Liste clôturée le <?= date('d/m/Y', strtotime($list['archived_at'])) ?>.</strong>
                La famille ne la voit plus et ne peut plus rien y réserver.
            </p>
            <button @click="setArchived(false)" class="shrink-0 px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-600 text-[10px] font-bold uppercase tracking-wider hover:border-<?= $color ?>-300 hover:text-<?= $color ?>-600 transition-all">
                Rouvrir la liste
            </button>
        </div>
    <?php endif; ?>

    <div class="mb-8 overflow-x-auto pb-2">
        <div class="flex items-center gap-4">
            <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest shrink-0">Filtrer par catégorie :</span>
            <div class="flex gap-2">
                <?php 
                    $activeClass = "bg-$color-600 text-white shadow-md shadow-$color-100";
                    $inactiveClass = "bg-white text-slate-400 border border-slate-200 hover:border-$color-300";
                ?>
                <a href="?id=<?= (int)$list['id'] ?>" 
                   class="px-4 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider transition-all <?= $currentCat === '' ? $activeClass : $inactiveClass ?>">
                   Tous
                </a>
                
                <?php foreach($categories as $cat): ?>
                    <a href="?id=<?= (int)$list['id'] ?>&cat=<?= urlencode($cat) ?>" 
                       class="px-4 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider transition-all <?= $currentCat === $cat ? $activeClass : $inactiveClass ?>">
                        <?= htmlspecialchars($cat) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div id="items-grid" class="flex flex-wrap gap-6">
        <?php if (empty($activeItems)): ?>
            <div class="w-full text-center py-20 bg-white rounded-3xl border-2 border-dashed border-slate-100">
                <p class="text-slate-300 font-bold uppercase text-[10px] tracking-widest"><?= empty($givenItems) ? 'Cette liste est vide' : 'Tous les cadeaux ont été offerts 🎉' ?></p>
            </div>
        <?php else: ?>
            <?php foreach ($activeItems as $item): ?>
                <div data-id="<?= $item['id'] ?>" class="w-full md:w-[calc(50%-0.75rem)] lg:w-[calc(33.333%-1rem)] bg-white rounded-2xl p-4 shadow-sm border border-slate-100 flex flex-col group relative transition-shadow hover:shadow-md <?= $item['priority'] == 3 ? "ring-1 ring-amber-400" : '' ?>">
                    
                    <div class="flex justify-between items-start mb-4">
                        <div class="flex items-center cursor-move text-slate-200 hover:text-<?= $color ?>-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/></svg>
                        </div>
                        <?php if ($item['is_taken'] && !$list['is_surprise']): ?>
                            <span class="bg-green-50 text-green-600 text-[8px] font-bold px-2 py-0.5 rounded-full uppercase tracking-tighter">
                                Réservé par <?= htmlspecialchars($item['taken_by'] ?: 'Quelqu\'un') ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="flex gap-4 mb-4">
                        <div class="w-20 h-20 shrink-0 bg-slate-50 rounded-xl overflow-hidden border border-slate-50">
                            <img src="<?= htmlspecialchars($item['image_url'] ?: 'assets/img/wishi-placeholder.png') ?>" class="w-full h-full object-cover">
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 mb-0.5">
                                <span class="text-[8px] font-black text-<?= $color ?>-500 uppercase tracking-widest truncate"><?= htmlspecialchars($item['category'] ?: 'Divers') ?></span>
                                <?php if($item['url']): ?>
                                    <span class="text-[7px] font-bold text-slate-300 uppercase tracking-widest ml-1 opacity-60 italic">
                                        via <?= \App\Utils\UrlUtils::getDomainLabel($item['url']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <h3 class="font-bold text-slate-800 leading-tight truncate-2-lines text-sm"><?= htmlspecialchars($item['title']) ?></h3>
                            <?php $priceHtml = \App\Utils\FormatUtils::formatDualPrice($item['price'], $item['currency'], $item['price_eur']); ?>
                            <?php if ($priceHtml !== ''): ?>
                                <p class="text-slate-900 mt-1"><?= $priceHtml ?></p>
                            <?php else: ?>
                                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-300 mt-1">Prix non indiqué</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($item['description'])): ?>
                        <p class="text-xs text-slate-500 leading-snug mb-3"><?= nl2br(htmlspecialchars($item['description'])) ?></p>
                    <?php endif; ?>

                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 mt-auto pt-3 border-t border-slate-50">
                        <button @click="editItem(<?= htmlspecialchars(json_encode(array_diff_key($item, $donorFields))) ?>)" class="text-[9px] font-bold text-slate-400 hover:text-<?= $color ?>-600 uppercase tracking-widest">Modifier</button>
                        <?php if (!empty($item['url'])): ?>
                            <a href="<?= htmlspecialchars($item['url']) ?>" target="_blank" rel="noreferrer noopener" class="text-[9px] font-bold text-slate-400 hover:text-<?= $color ?>-600 uppercase tracking-widest">Voir</a>
                        <?php endif; ?>
                        <?php if (!empty($otherLists)): ?>
                            <button @click="openMove(<?= (int)$item['id'] ?>, <?= htmlspecialchars(json_encode($item['title']), ENT_QUOTES, 'UTF-8') ?>)" class="text-[9px] font-bold text-slate-400 hover:text-<?= $color ?>-600 uppercase tracking-widest">Déplacer</button>
                        <?php endif; ?>
                        <button @click="setGiven(<?= (int)$item['id'] ?>, true)" title="Je l'ai reçu : le ranger dans « Déjà offerts »" class="text-[9px] font-bold text-slate-400 hover:text-green-600 uppercase tracking-widest">Offert</button>
                        <button @click="confirmDeletion(<?= (int)$item['id'] ?>, <?= htmlspecialchars(json_encode($item['is_taken'] && !$list['is_surprise'] ? ($item['taken_by'] ?: 'Quelqu\'un') : ''), ENT_QUOTES, 'UTF-8') ?>)" class="text-[9px] font-bold text-slate-300 hover:text-red-500 uppercase tracking-widest ml-auto">Supprimer</button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if (!empty($givenItems)): ?>
        <details class="group mt-10 bg-white/60 rounded-3xl border border-slate-200">
            <summary class="flex items-center justify-between gap-3 px-6 py-4 cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                <span class="font-black text-slate-500">📦 Déjà offerts <span class="font-bold text-slate-400">(<?= count($givenItems) ?>)</span></span>
                <svg class="w-5 h-5 shrink-0 text-slate-400 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="3" d="M19 9l-7 7-7-7"/></svg>
            </summary>
            <ul class="px-6 pb-6 space-y-2">
                <?php foreach ($givenItems as $item): ?>
                    <li class="flex items-center gap-3 rounded-2xl bg-white p-3 border border-slate-100 opacity-70">
                        <img src="<?= htmlspecialchars($item['image_url'] ?: 'assets/img/wishi-placeholder.png') ?>" alt=""
                             class="w-12 h-12 shrink-0 rounded-lg object-cover bg-slate-50 grayscale">
                        <div class="flex-1 min-w-0">
                            <p class="font-bold text-slate-600 text-sm leading-tight truncate"><?= htmlspecialchars($item['title']) ?></p>
                            <p class="text-[11px] text-slate-400">
                                Offert par <?= htmlspecialchars($item['taken_by'] ?: 'quelqu\'un') ?>
                                le <?= date('d/m/Y', strtotime($item['given_at'])) ?>
                            </p>
                        </div>
                        <button @click="setGiven(<?= (int)$item['id'] ?>, false)" title="Remettre dans les cadeaux à offrir" class="text-[9px] font-bold text-slate-400 hover:text-<?= $color ?>-600 uppercase tracking-widest whitespace-nowrap">↩︎ Pas encore offert</button>
                        <?php if (!empty($otherLists)): ?>
                            <button @click="openMove(<?= (int)$item['id'] ?>, <?= htmlspecialchars(json_encode($item['title']), ENT_QUOTES, 'UTF-8') ?>)" class="text-[9px] font-bold text-slate-400 hover:text-<?= $color ?>-600 uppercase tracking-widest">Déplacer</button>
                        <?php endif; ?>
                        <button @click="confirmDeletion(<?= (int)$item['id'] ?>)" class="text-[9px] font-bold text-slate-300 hover:text-red-500 uppercase tracking-widest">Supprimer</button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <!-- Edit Modal -->
    <div x-show="editModalOpen" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[100] flex items-center justify-center p-4" x-cloak x-transition>
        <div class="bg-white rounded-3xl p-8 max-w-lg w-full shadow-2xl overflow-y-auto max-h-[90vh]" @click.away="editModalOpen = false">
            <h2 class="text-xl font-bold text-slate-900 mb-8">Modifier le vœu</h2>
            <div class="space-y-6">
                <div>
                    <label class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1 block">Titre</label>
                    <textarea x-model="form.title" rows="2" class="w-full border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-bold resize-none bg-transparent"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-8">
                    <div>
                        <label class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1 block">Prix</label>
                        <div class="flex items-center gap-2 min-w-0">
                            <input type="number" step="0.01" x-model="form.price" class="flex-grow min-w-0 border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-bold text-lg bg-transparent">
                            <select x-model="form.currency" class="shrink-0 border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-bold bg-transparent cursor-pointer">
                                <option value="EUR">€</option>
                                <option value="USD">$</option>
                                <option value="GBP">£</option>
                            </select>
                        </div>
                        <template x-if="form.currency !== 'EUR' && form.price > 0">
                            <div class="mt-1 text-[9px] text-slate-400 font-medium">
                                Estimation : <span class="text-<?= $color ?>-600 font-bold" x-text="indicativePriceEur"></span> <span class="text-<?= $color ?>-600 font-bold">€</span>
                            </div>
                        </template>
                    </div>
                    <div>
                        <label class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1 block">Priorité</label>
                        <select x-model="form.priority" class="w-full border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-bold bg-transparent">
                            <option value="1">Normal</option>
                            <option value="2">Important</option>
                            <option value="3">🔥 Coup de coeur</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1 block">Catégorie</label>
                    <input type="text" x-model="form.category" list="cat-edit-list" class="w-full border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-bold bg-transparent">
                    <datalist id="cat-edit-list"><?php foreach($categories as $cat): ?><option value="<?= htmlspecialchars($cat) ?>"><?php endforeach; ?></datalist>
                </div>
                <div>
                    <div class="flex items-center justify-between gap-3 mb-1">
                        <label class="text-[10px] font-black uppercase text-slate-400 tracking-widest block">Description</label>
                        <button type="button" x-show="aiEnabled" x-cloak @click="describe()" :disabled="!form.title || describing"
                                class="px-3 py-1 bg-slate-100 text-slate-500 rounded-lg text-[9px] font-bold uppercase tracking-wider hover:bg-<?= $color ?>-100 hover:text-<?= $color ?>-600 transition-all disabled:opacity-50">
                            <span x-show="!describing" x-text="(form.description || '').trim() ? '✨ Réécrire avec l’IA' : '✨ Rédiger avec l’IA'"></span>
                            <span x-show="describing">✨ L’IA rédige…</span>
                        </button>
                    </div>
                    <textarea x-model="form.description" :disabled="describing" rows="3" class="disabled:opacity-60 w-full border border-slate-100 rounded-xl p-3 outline-none focus:border-<?= $color ?>-500 font-medium text-sm bg-slate-50 transition-all" placeholder="Détails, taille, couleur..."></textarea>
                </div>
                <div>
                    <label for="product_url" class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1 block">Lien du produit</label>
                    <div class="flex gap-2">
                        <input id="product_url" type="url" x-model="form.url" class="flex-1 border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-mono text-[10px] text-slate-500 bg-transparent">
                        <button @click="scrapeUrl()" :disabled="loading" class="px-3 py-1 bg-slate-100 text-slate-500 rounded-lg text-[9px] font-bold uppercase tracking-wider hover:bg-<?= $color ?>-100 hover:text-<?= $color ?>-600 transition-all disabled:opacity-50">
                            <span x-show="!loading">Mettre à jour ✨</span>
                            <span x-show="loading">...</span>
                        </button>
                    </div>
                </div>

                <div>
                    <div class="flex justify-between items-end mb-1">
                        <label class="text-[10px] font-black uppercase text-slate-400 tracking-widest block">Image</label>
                        <template x-if="images.length > 1">
                            <div class="flex items-center gap-2">
                                <button @click.prevent="prevImage()" class="p-1 text-slate-400 hover:text-<?= $color ?>-600 transition-colors"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="3" d="M15 19l-7-7 7-7"/></svg></button>
                                <span class="text-[9px] font-bold text-slate-400"><span x-text="currentImageIndex + 1"></span>/<span x-text="images.length"></span></span>
                                <button @click.prevent="nextImage()" class="p-1 text-slate-400 hover:text-<?= $color ?>-600 transition-colors"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="3" d="M9 5l7 7-7 7"/></svg></button>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-4 items-start">
                        <div class="w-16 h-16 shrink-0 bg-slate-50 rounded-xl overflow-hidden border border-slate-100">
                            <template x-if="form.image_url">
                                <img :src="form.image_url" class="w-full h-full object-cover">
                            </template>
                        </div>
                        <input type="text" x-model="form.image_url" class="flex-1 border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-mono text-[10px] text-slate-500 bg-transparent" placeholder="URL de l'image">
                    </div>
                </div>
            </div>
            <div class="mt-10 flex gap-3">
                <button @click="saveEdit()" class="flex-1 py-4 bg-<?= $color ?>-600 text-white rounded-xl font-bold hover:brightness-110 transition-all">Enregistrer</button>
                <button @click="editModalOpen = false" class="px-6 py-4 text-slate-400 font-bold uppercase tracking-widest text-xs">Annuler</button>
            </div>
        </div>
    </div>

    <!-- Move Modal -->
    <div x-show="moveModalOpen" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[110] flex items-center justify-center p-4" x-cloak x-transition>
        <div class="bg-white rounded-3xl p-8 max-w-sm w-full shadow-2xl" @click.away="moveModalOpen = false">
            <h3 class="text-lg font-bold text-slate-900 mb-1">Déplacer ce vœu</h3>
            <p class="text-slate-500 text-xs mb-6 truncate-2-lines" x-text="moveItem.title"></p>
            <label class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1 block">Vers la liste</label>
            <select x-model="moveTarget" class="w-full border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-bold bg-transparent mb-3">
                <template x-for="l in otherLists" :key="l.id">
                    <option :value="String(l.id)" x-text="l.name + (l.archived ? ' (clôturée)' : '')"></option>
                </template>
            </select>
            <p class="text-[10px] text-slate-400 leading-snug mb-8">Il arrive en tête de l'autre liste et garde sa réservation s'il en a une.</p>
            <div class="flex flex-col gap-2">
                <button @click="executeMove()" :disabled="moving || !moveTarget" class="w-full py-4 bg-<?= $color ?>-600 text-white rounded-xl font-bold hover:brightness-110 transition-all disabled:opacity-50">
                    <span x-text="moving ? 'Déplacement…' : 'Déplacer'"></span>
                </button>
                <button @click="moveModalOpen = false" class="w-full py-3 text-slate-400 font-bold text-[10px] uppercase tracking-widest">Annuler</button>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <div x-show="deleteModalOpen" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[110] flex items-center justify-center p-4" x-cloak x-transition>
        <div class="bg-white rounded-3xl p-8 max-w-sm w-full shadow-2xl text-center">
            <h3 class="text-lg font-bold text-slate-900 mb-2">Supprimer ce vœu ?</h3>
            <?php if ($list['is_surprise']): ?>
                <p class="text-slate-500 text-sm mb-8 leading-snug">Quelqu'un l'a peut-être déjà réservé, ou même acheté&nbsp;: en mode surprise, Wishi ne peut pas te le dire. Si c'est le cas, cette personne sera prévenue sur sa page «&nbsp;Mes cadeaux&nbsp;». Cette action est irréversible.</p>
            <?php else: ?>
                <p x-show="takenBy" class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-2xl p-4 mb-4 leading-snug">⚠️ <strong x-text="takenBy"></strong> l'a déjà réservé, et l'a peut-être acheté. Préviens cette personne avant de le supprimer.</p>
                <p class="text-slate-400 text-xs mb-8 italic">Cette action est irréversible.</p>
            <?php endif; ?>
            <div class="flex flex-col gap-2">
                <button @click="executeDelete()" class="w-full py-4 bg-red-500 text-white rounded-xl font-bold hover:bg-red-600 transition-all">Oui, supprimer</button>
                <button @click="deleteModalOpen = false" class="w-full py-3 text-slate-400 font-bold text-[10px] uppercase tracking-widest">Annuler</button>
            </div>
        </div>
    </div>

    <!-- Share Modal -->
    <div x-show="shareModalOpen" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm" x-transition>
        <div class="bg-white rounded-3xl p-8 max-w-md w-full shadow-2xl relative border border-slate-100" @click.away="shareModalOpen = false">
            <button @click="shareModalOpen = false" class="absolute top-6 right-6 text-slate-300 hover:text-slate-600"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            
            <div class="text-center mb-8">
                <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Partager la liste</h2>
                <p class="text-slate-400 text-xs mt-1">Lien public pour tes proches.</p>
            </div>

            <div class="bg-slate-50 rounded-xl p-4 mb-8 flex items-center justify-between border border-slate-100" x-data="{ showUrl: false, shareUrl: window.location.origin + '/view.php?s=<?= $list['slug_public'] ?>' }">
                <div class="truncate font-mono text-[10px] text-slate-500 flex-1 mr-4">
                    <span x-show="!showUrl">••••••••••••••••••••••••••••••</span>
                    <span x-show="showUrl" x-text="shareUrl"></span>
                </div>
                <button @click="showUrl = !showUrl" class="text-slate-400 hover:text-<?= $color ?>-600 transition-colors">
                    <svg x-show="!showUrl" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    <svg x-show="showUrl" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a10.025 10.025 0 014.132-5.411m0 0L21.241 21M17.89 12.003a3.315 3.315 0 01-1.025 2.411m-1.782-1.782a3.315 3.315 0 012.807-2.807M9.6 9.6L21.241 21"/></svg>
                </button>
            </div>

            <div class="grid grid-cols-3 gap-4" x-data="{ copied: false, shareUrl: window.location.origin + '/view.php?s=<?= $list['slug_public'] ?>' }">
                <button @click="navigator.clipboard.writeText(shareUrl); copied = true; setTimeout(() => copied = false, 2000)" class="flex flex-col items-center gap-2 group">
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center transition-all" :class="copied ? 'bg-green-500 text-white' : 'bg-slate-50 text-slate-400 group-hover:bg-slate-900 group-hover:text-white'">
                        <svg x-show="!copied" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2"/></svg>
                        <svg x-show="copied" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                    </div>
                    <span class="text-[8px] font-bold uppercase tracking-widest text-slate-400" x-text="copied ? 'Copié' : 'Copier'"></span>
                </button>
                <a :href="'https://wa.me/?text=' + encodeURIComponent('Ma liste Wishi : ' + shareUrl)" target="_blank" class="flex flex-col items-center gap-2 group">
                    <div class="w-12 h-12 rounded-xl bg-slate-50 text-slate-400 group-hover:bg-[#25D366] group-hover:text-white flex items-center justify-center transition-all"><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg></div>
                    <span class="text-[8px] font-bold uppercase tracking-widest text-slate-400">WhatsApp</span>
                </a>
                <a :href="'mailto:?subject=Ma liste de souhaits&body=' + encodeURIComponent('Coucou ! Voici ma liste : ' + shareUrl)" class="flex flex-col items-center gap-2 group">
                    <div class="w-12 h-12 rounded-xl bg-slate-50 text-slate-400 group-hover:bg-slate-900 group-hover:text-white flex items-center justify-center transition-all"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" stroke-width="2"/></svg></div>
                    <span class="text-[8px] font-bold uppercase tracking-widest text-slate-400">Email</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Settings Modal -->
    <div x-show="settingsModalOpen" x-cloak class="fixed inset-0 z-[130] flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm" x-transition>
        <div class="bg-white rounded-3xl p-8 max-w-lg w-full shadow-2xl relative border border-slate-100" @click.away="settingsModalOpen = false">
            <h2 class="text-xl font-bold text-slate-900 mb-8">Réglages de la liste</h2>

            <div class="space-y-6">
                <div>
                    <label class="text-[10px] font-black uppercase text-slate-400 tracking-widest block mb-2">Titre de l'événement</label>
                    <input type="text" x-model="listSettings.name" class="w-full border-b border-slate-200 py-2 outline-none focus:border-<?= $color ?>-500 font-bold text-lg bg-transparent">
                </div>

                <div class="flex items-center justify-between p-4 bg-slate-50 rounded-2xl border border-slate-100 mb-4">
                    <div>
                        <label class="text-sm font-bold text-slate-800">Mode Surprise 🎁</label>
                        <p class="text-[9px] text-slate-400 uppercase font-black tracking-widest leading-tight">Masquer les réservations sur cet écran</p>
                    </div>
                    <div class="relative inline-block w-10 align-middle select-none transition duration-200 ease-in">
                        <input type="checkbox" x-model="listSettings.is_surprise"
                               class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 appearance-none cursor-pointer border-gray-300 z-10"/>
                        <label class="toggle-label block overflow-hidden h-6 rounded-full bg-gray-300 cursor-pointer"></label>
                    </div>
                </div>

                <div class="flex items-center justify-between p-4 bg-slate-50 rounded-2xl border border-slate-100 mb-4">
                    <div>
                        <label class="text-sm font-bold text-slate-800">Visible par la famille 🏠</label>
                        <p class="text-[9px] text-slate-400 uppercase font-black tracking-widest leading-tight">Apparaît sur l'accueil Wishi et dans l'univers public du profil. Sinon, uniquement accessible par le lien direct.</p>
                    </div>
                    <div class="relative inline-block w-10 align-middle select-none transition duration-200 ease-in">
                        <input type="checkbox" x-model="listSettings.hub_visible"
                               class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 appearance-none cursor-pointer border-gray-300 z-10"/>
                        <label class="toggle-label block overflow-hidden h-6 rounded-full bg-gray-300 cursor-pointer"></label>
                    </div>
                </div>

                <style>
                    .toggle-checkbox:checked { right: 0; border-color: #1e293b; }
                    .toggle-checkbox:checked + .toggle-label { background-color: #1e293b; }
                    .toggle-checkbox { right: 16px; transition: all 0.3s; }
                </style>

                <div class="p-4 bg-slate-50 rounded-2xl border border-slate-100">
                    <?php if ($isArchived): ?>
                        <p class="text-sm font-bold text-slate-800 mb-1">📦 Liste clôturée</p>
                        <p class="text-[10px] text-slate-400 leading-snug mb-3">Grisée en bas de ton univers, invisible pour la famille.</p>
                        <button @click="setArchived(false)" class="w-full py-2.5 px-4 rounded-xl bg-white border border-slate-200 text-slate-600 text-[10px] font-bold uppercase tracking-wider hover:bg-slate-100 transition-all">Rouvrir la liste</button>
                    <?php else: ?>
                        <p class="text-sm font-bold text-slate-800 mb-1">🎉 Les cadeaux ont été offerts&nbsp;?</p>
                        <p class="text-[10px] text-slate-400 leading-snug mb-3">Clôture la liste : elle passe en grisé en bas de ton univers et la famille ne la voit plus. Rien n'est supprimé.</p>
                        <button @click="setArchived(true)" class="w-full py-2.5 px-4 rounded-xl bg-slate-900 text-white text-[10px] font-bold uppercase tracking-wider hover:bg-slate-700 transition-all">📦 Clôturer la liste</button>
                    <?php endif; ?>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <button @click="resetReservations()" class="py-2.5 px-4 rounded-xl bg-slate-50 text-slate-600 text-[10px] font-bold uppercase tracking-wider hover:bg-slate-100 transition-all">
                        🔄 Reset réservations
                    </button>
                    <button @click="deleteList()" class="py-2.5 px-4 rounded-xl bg-red-50 text-red-500 text-[10px] font-bold uppercase tracking-wider hover:bg-red-100 transition-all">
                        🗑️ Supprimer la liste
                    </button>
                </div>
            </div>

            <div class="mt-10 flex gap-3 pt-6 border-t border-slate-50">
                <button @click="saveSettings()" class="flex-1 py-4 bg-<?= $color ?>-600 text-white rounded-xl font-bold hover:brightness-110 shadow-lg shadow-<?= $color ?>-100">Sauvegarder</button>
                <button @click="settingsModalOpen = false" class="px-6 py-4 text-slate-400 font-bold uppercase tracking-widest text-[10px]">Annuler</button>
            </div>
        </div>
    </div>

    <!-- Mise à jour des descriptions par IA -->
    <div x-show="bulk.open" x-cloak class="fixed inset-0 z-[130] flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm" x-transition>
        <div class="bg-white rounded-3xl p-8 max-w-lg w-full shadow-2xl relative border border-slate-100">
            <h2 class="text-xl font-bold text-slate-900 mb-2">✨ Descriptions par l’IA</h2>
            <p class="text-sm text-slate-500 leading-snug mb-6">L’IA rédige une fiche de 2 à 3 phrases pour chaque cadeau, à partir de son titre, de sa page produit et de la liste. Les descriptions sont enregistrées au fur et à mesure.</p>

            <!-- Choix -->
            <div x-show="!bulk.running && !bulk.finished" class="space-y-3">
                <label class="flex items-start gap-3 p-4 rounded-2xl border cursor-pointer transition-all"
                       :class="bulk.mode === 'missing' ? 'border-<?= $color ?>-200 bg-<?= $color ?>-50' : 'border-slate-200'"
                       :style="aiMissingCount === 0 ? 'opacity:.5;pointer-events:none' : ''">
                    <input type="radio" value="missing" x-model="bulk.mode" class="mt-1" :disabled="aiMissingCount === 0">
                    <span class="text-sm text-slate-600 leading-snug">
                        <strong class="text-slate-800 block">Seulement ceux sans description</strong>
                        <span x-text="aiMissingCount + ' cadeau' + (aiMissingCount > 1 ? 'x' : '')"></span>
                    </span>
                </label>
                <label class="flex items-start gap-3 p-4 rounded-2xl border cursor-pointer transition-all"
                       :class="bulk.mode === 'all' ? 'border-<?= $color ?>-200 bg-<?= $color ?>-50' : 'border-slate-200'">
                    <input type="radio" value="all" x-model="bulk.mode" class="mt-1">
                    <span class="text-sm text-slate-600 leading-snug">
                        <strong class="text-slate-800 block">Tous les cadeaux</strong>
                        <span x-text="aiItems.length + ' cadeau' + (aiItems.length > 1 ? 'x' : '') + ' : les descriptions existantes sont réécrites, en gardant leurs précisions (taille, couleur…)'"></span>
                    </span>
                </label>
                <p class="text-xs text-slate-400 leading-snug px-1">Compte quelques secondes par cadeau. Tu peux arrêter à tout moment.</p>
                <div class="flex gap-3 pt-3">
                    <button type="button" @click="bulk.open = false" class="flex-1 py-3 rounded-xl bg-slate-50 text-slate-500 font-bold text-sm hover:bg-slate-100 transition-colors">Annuler</button>
                    <button type="button" @click="runBulk()" class="flex-[2] py-3 rounded-xl bg-<?= $color ?>-600 text-white font-bold text-sm hover:brightness-110 transition-all">Lancer</button>
                </div>
            </div>

            <!-- Progression et bilan -->
            <div x-show="bulk.running || bulk.finished">
                <div class="flex justify-between text-sm font-bold text-slate-700 mb-2">
                    <span x-text="bulk.running ? 'En cours…' : 'Terminé'"></span>
                    <span x-text="bulk.done + ' / ' + bulk.total"></span>
                </div>
                <div class="h-3 rounded-full bg-slate-100 overflow-hidden mb-3">
                    <div class="h-full bg-<?= $color ?>-600 transition-all duration-500" :style="'width:' + (bulk.total ? Math.round(bulk.done / bulk.total * 100) : 0) + '%'"></div>
                </div>
                <p x-show="bulk.running" class="text-xs text-slate-500 truncate mb-4" x-text="'✨ ' + bulk.current"></p>
                <p x-show="bulk.finished" class="text-sm text-slate-600 mb-3" x-text="bulk.ok + ' description' + (bulk.ok > 1 ? 's' : '') + ' enregistrée' + (bulk.ok > 1 ? 's' : '') + '.'"></p>
                <p x-show="bulk.message" class="text-sm font-bold text-amber-700 mb-3" x-text="bulk.message"></p>
                <div x-show="bulk.errors.length" class="mb-4 rounded-2xl bg-red-50 border border-red-100 p-3 max-h-32 overflow-y-auto">
                    <template x-for="err in bulk.errors"><p class="text-xs text-red-700 leading-snug" x-text="err"></p></template>
                </div>
                <button type="button" @click="closeBulk()" :disabled="bulk.running && bulk.stop"
                        class="w-full py-3 rounded-xl font-bold text-sm transition-all disabled:opacity-50"
                        :class="bulk.running ? 'bg-slate-50 text-slate-600 hover:bg-slate-100' : 'bg-<?= $color ?>-600 text-white hover:brightness-110'"
                        x-text="bulk.running ? (bulk.stop ? 'Arrêt après ce cadeau…' : 'Arrêter') : 'Fermer'"></button>
            </div>
        </div>
    </div>

</div>
