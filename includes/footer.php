<?php
declare(strict_types=1);
?>
  <footer class="footer">
    <div class="container footer-inner">
      <div>
        <strong style="color:var(--green-700);">PetFinder</strong> — Seu melhor amigo pode estar mais perto do que você imagina.
      </div>
      <div>
        Comunidade unida para reencontros seguros • <?= date('Y') ?> •
        <a href="<?= e(baseUrl('admin.php')) ?>" style="color:var(--green-700);font-weight:600;">Painel Admin</a>
      </div>
    </div>
  </footer>

  <!-- Modal de contato protegido -->
  <div id="contact-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="contact-modal-title">
    <div class="modal-card">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
        <h3 id="contact-modal-title" style="margin:0;font-size:1.15rem;">Informações de contato</h3>
        <button type="button" class="btn btn-ghost btn-sm" data-close-modal aria-label="Fechar">✕</button>
      </div>
      <div id="contact-modal-body"></div>
    </div>
  </div>

  <!-- Barra de navegação mobile estilo Instagram -->
  <nav class="mobile-bottom-nav" style="grid-template-columns: repeat(5, 1fr);" aria-label="Menu rápido">
    <a class="mobile-nav-item <?= ($currentPage ?? '') === 'index.php' ? 'active' : '' ?>" href="<?= e(baseUrl('index.php')) ?>">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
      <span>Início</span>
    </a>
    <a class="mobile-nav-item <?= ($currentPage ?? '') === 'feed.php' ? 'active' : '' ?>" href="<?= e(baseUrl('feed.php')) ?>">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
      <span>Feed</span>
    </a>
    <a class="mobile-nav-item <?= ($currentPage ?? '') === 'recompensas.php' ? 'active' : '' ?>" href="<?= e(baseUrl('recompensas.php')) ?>">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
      <span>Prêmios</span>
    </a>
    <a class="mobile-nav-item highlight <?= ($currentPage ?? '') === 'cadastrar_animal.php' ? 'active' : '' ?>" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
      <span>Publicar</span>
    </a>
    <a class="mobile-nav-item <?= in_array($currentPage ?? '', ['perfil.php', 'auth.php'], true) ? 'active' : '' ?>" href="<?= e(baseUrl(!empty($currentUser) ? 'perfil.php' : 'auth.php')) ?>">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      <span><?= !empty($currentUser) ? 'Perfil' : 'Entrar' ?></span>
    </a>
  </nav>

  <?php $jsVer = @filemtime(__DIR__ . '/../assets/js/app.js') ?: '20261209'; ?>
  <script src="<?= e(baseUrl('assets/js/app.js')) ?>?v=<?= e((string) $jsVer) ?>"></script>
</body>
</html>
