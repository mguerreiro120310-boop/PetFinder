(function () {
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const basePath = document.querySelector('meta[name="base-url"]')?.content || '';

  function showToast(message) {
    let toast = document.getElementById('pf-toast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'pf-toast';
      toast.className = 'toast';
      document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('show');
    clearTimeout(toast._timer);
    toast._timer = setTimeout(() => toast.classList.remove('show'), 2800);
  }

  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  // Carrossel de fotos (até 3 fotos por animal)
  document.querySelectorAll('[data-carousel]').forEach((carousel) => {
    const slides = Array.from(carousel.querySelectorAll('[data-carousel-slide]'));
    const dots = Array.from(carousel.querySelectorAll('[data-carousel-dot]'));
    const counter = carousel.querySelector('[data-carousel-counter]');
    if (slides.length <= 1) return;

    let current = 0;
    const render = (nextIndex) => {
      current = (nextIndex + slides.length) % slides.length;
      slides.forEach((s, i) => s.classList.toggle('active', i === current));
      dots.forEach((d, i) => d.classList.toggle('active', i === current));
      if (counter) {
        counter.textContent = `${current + 1} / ${slides.length}`;
      }
    };

    carousel.querySelector('[data-carousel-prev]')?.addEventListener('click', () => render(current - 1));
    carousel.querySelector('[data-carousel-next]')?.addEventListener('click', () => render(current + 1));
    dots.forEach((dot, i) => dot.addEventListener('click', () => render(i)));
  });

  // Focar campo de comentário
  document.addEventListener('click', (event) => {
    const focusBtn = event.target.closest('[data-focus-comment]');
    if (!focusBtn) return;
    const pubId = focusBtn.dataset.pubId;
    const input = document.querySelector(`#comment-input-${pubId}`);
    if (input) {
      input.focus();
      input.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  });

  // Pré-preencher nome salvo para comentários de visitantes
  const savedCommentName = localStorage.getItem('pf_comment_name') || '';
  if (savedCommentName) {
    document.querySelectorAll('[data-comment-author]').forEach((el) => {
      if (!el.value) el.value = savedCommentName;
    });
  }

  // Enviar comentário em tempo real (sem login)
  document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-comment-form]');
    if (!form) return;
    event.preventDefault();

    const pubId = Number(form.dataset.pubId);
    const nameInput = form.querySelector('input[name="autor_nome"]');
    const input = form.querySelector('input[name="texto"]');
    const autorNome = nameInput ? nameInput.value.trim() : '';
    const texto = input ? input.value.trim() : '';
    if (!autorNome || !texto) {
      showToast('Informe seu nome e o comentário.');
      return;
    }

    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;

    try {
      const res = await fetch(`${basePath}/api/comment.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id_publicacao: pubId,
          autor_nome: autorNome,
          texto,
          csrf_token: csrfToken,
        }),
      });
      const data = await res.json();
      if (!data.ok) {
        showToast(data.error || 'Não foi possível comentar.');
        return;
      }

      try {
        localStorage.setItem('pf_comment_name', autorNome);
      } catch (e) {}

      const list = document.querySelector(`#comments-list-${pubId}`);
      if (list && data.comment) {
        const emptyHint = list.querySelector('[data-empty-comments]');
        if (emptyHint) emptyHint.remove();

        const item = document.createElement('div');
        item.className = 'comment-item';
        item.innerHTML = `
          <div class="avatar avatar-sm">${escapeHtml(data.comment.iniciais)}</div>
          <div class="comment-bubble">
            <div class="comment-head">
              <span class="comment-author">${escapeHtml(data.comment.autor_nome)}</span>
              <span class="comment-time">${escapeHtml(data.comment.tempo)}</span>
            </div>
            <div>${escapeHtml(data.comment.texto)}</div>
          </div>
        `;
        list.appendChild(item);
      }

      const countSpan = document.querySelector(`[data-comment-count="${pubId}"]`);
      if (countSpan) {
        const total = Number(data.total) || 0;
        countSpan.textContent = total === 1 ? '1 comentário' : `${total} comentários`;
      }

      if (input) {
        input.value = '';
        input.dispatchEvent(new Event('input'));
      }
      showToast('Comentário publicado!');
    } catch (err) {
      showToast('Erro ao enviar comentário.');
    } finally {
      if (submitBtn) submitBtn.disabled = false;
    }
  });

  // Compartilhar publicação
  document.addEventListener('click', async (event) => {
    const shareBtn = event.target.closest('[data-share-btn]');
    if (!shareBtn) return;

    const pubId = shareBtn.dataset.pubId;
    const petName = shareBtn.dataset.petName || 'este animal';
    const shareUrl = `${window.location.origin}${basePath}/publicacao.php?id=${pubId}`;

    if (navigator.share) {
      try {
        await navigator.share({
          title: `PetFinder — Ajude a encontrar ${petName}`,
          text: `Ajude a divulgar ${petName} no PetFinder!`,
          url: shareUrl,
        });
        return;
      } catch (e) {
        // Fallback para copiar link
      }
    }

    try {
      await navigator.clipboard.writeText(shareUrl);
      showToast('Link da publicação copiado para compartilhar!');
    } catch (e) {
      prompt('Copie o link para compartilhar:', shareUrl);
    }
  });

  // Alterar status (Perdido / Encontrado)
  document.addEventListener('click', async (event) => {
    const statusBtn = event.target.closest('[data-toggle-status]');
    if (!statusBtn) return;

    const pubId = Number(statusBtn.dataset.pubId);
    const targetStatus = statusBtn.dataset.targetStatus;

    try {
      const res = await fetch(`${basePath}/api/status.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id_publicacao: pubId,
          status: targetStatus,
          csrf_token: csrfToken,
        }),
      });
      const data = await res.json();
      if (!data.ok) {
        showToast(data.error || 'Erro ao atualizar status.');
        return;
      }
      showToast(
        data.status === 'encontrado'
          ? 'Que ótima notícia! Status atualizado para Encontrado.'
          : 'Status atualizado para Animal Perdido.'
      );
      setTimeout(() => window.location.reload(), 650);
    } catch (err) {
      showToast('Erro de rede ao atualizar status.');
    }
  });

  // Modal de contato protegido ("Tenho informações")
  const contactModal = document.getElementById('contact-modal');
  const contactModalBody = document.getElementById('contact-modal-body');

  document.addEventListener('click', async (event) => {
    const contactBtn = event.target.closest('[data-contact-btn]');
    if (!contactBtn) return;

    const pubId = Number(contactBtn.dataset.pubId);
    if (!contactModal || !contactModalBody) return;

    contactModalBody.innerHTML = '<p style="color:var(--text-muted);margin:0;">Carregando contato protegido...</p>';
    contactModal.classList.add('open');

    try {
      const res = await fetch(`${basePath}/api/contact.php?id=${pubId}`);
      const data = await res.json();

      if (!data.ok) {
        contactModalBody.innerHTML = `<p style="color:var(--danger);">${escapeHtml(data.error || 'Erro ao obter contato.')}</p>`;
        return;
      }

      contactModalBody.innerHTML = `
        <p style="margin:0 0 12px;color:var(--text-muted);">
          Contato direto do responsável por <strong>${escapeHtml(data.animal_nome)}</strong>:
        </p>
        <div style="background:var(--green-50);border:1px solid var(--green-100);border-radius:12px;padding:14px;margin-bottom:16px;">
          <div style="font-weight:700;color:var(--green-900);">${escapeHtml(data.tutor_nome)}</div>
          <div style="font-size:1.15rem;font-weight:800;color:var(--green-700);margin-top:4px;">${escapeHtml(data.contato)}</div>
          <div style="font-size:0.84rem;color:var(--text-muted);margin-top:4px;">Local: ${escapeHtml(data.localizacao)}</div>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
          ${data.whatsapp_url ? `<a class="btn btn-primary" target="_blank" rel="noopener noreferrer" href="${escapeHtml(data.whatsapp_url)}">Conversar no WhatsApp</a>` : ''}
          ${data.tel_url ? `<a class="btn btn-outline" href="${escapeHtml(data.tel_url)}">Ligar agora</a>` : ''}
        </div>
      `;
    } catch (err) {
      contactModalBody.innerHTML = '<p style="color:var(--danger);">Erro ao carregar informações de contato.</p>';
    }
  });

  document.addEventListener('click', (event) => {
    if (event.target.matches('[data-close-modal]') || event.target === contactModal) {
      contactModal?.classList.remove('open');
    }
  });

  // Preview acumulativo de até 3 fotos com botão de remoção individual
  const photosInput = document.getElementById('pet-photos-input');
  const photosPreview = document.getElementById('pet-photos-preview');
  const photosHint = document.getElementById('pet-photos-hint');
  const photosCount = document.getElementById('pet-photos-count');
  if (photosInput && photosPreview) {
    let selectedFiles = [];

    const syncInputFiles = () => {
      if (typeof DataTransfer !== 'undefined') {
        const dt = new DataTransfer();
        selectedFiles.forEach((f) => dt.items.add(f));
        photosInput.files = dt.files;
      }
    };

    const renderPhotoPreviews = () => {
      photosPreview.innerHTML = '';
      if (photosCount) photosCount.textContent = `${selectedFiles.length} / 3 fotos`;
      if (photosHint) {
        photosHint.textContent = selectedFiles.length >= 3
          ? 'Limite de 3 fotos atingido (clique no × para trocar alguma)'
          : selectedFiles.length
            ? `${selectedFiles.length} foto(s) pronta(s) — clique para adicionar mais`
            : 'JPG, PNG ou WEBP até 5 MB cada — você pode adicionar uma por vez ou selecionar até 3 juntas';
      }

      selectedFiles.forEach((file, index) => {
        const reader = new FileReader();
        reader.onload = (ev) => {
          const wrap = document.createElement('div');
          wrap.className = 'upload-preview-item';

          const img = document.createElement('img');
          img.src = String(ev.target?.result || '');
          img.alt = file.name;

          const removeBtn = document.createElement('button');
          removeBtn.type = 'button';
          removeBtn.className = 'upload-preview-remove';
          removeBtn.setAttribute('aria-label', `Remover foto ${index + 1}`);
          removeBtn.textContent = '×';
          removeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            selectedFiles.splice(index, 1);
            syncInputFiles();
            renderPhotoPreviews();
          });

          wrap.appendChild(img);
          wrap.appendChild(removeBtn);
          photosPreview.appendChild(wrap);
        };
        reader.readAsDataURL(file);
      });
    };

    photosInput.addEventListener('change', () => {
      const incoming = Array.from(photosInput.files || []);
      if (!incoming.length) return;

      if (selectedFiles.length + incoming.length > 3) {
        showToast('Você pode enviar no máximo 3 fotos por animal.');
        const space = Math.max(0, 3 - selectedFiles.length);
        selectedFiles = selectedFiles.concat(incoming.slice(0, space));
      } else {
        selectedFiles = selectedFiles.concat(incoming);
      }
      syncInputFiles();
      renderPhotoPreviews();
    });
  }

  // Máscara simples de telefone brasileiro
  document.querySelectorAll('[data-phone-mask]').forEach((input) => {
    input.addEventListener('input', () => {
      let v = input.value.replace(/\D/g, '').slice(0, 11);
      if (v.length > 6) {
        v = v.length === 11
          ? `(${v.slice(0, 2)}) ${v.slice(2, 7)}-${v.slice(7)}`
          : `(${v.slice(0, 2)}) ${v.slice(2, 6)}-${v.slice(6)}`;
      } else if (v.length > 2) {
        v = `(${v.slice(0, 2)}) ${v.slice(2)}`;
      }
      input.value = v;
    });
  });

  // Contador dinâmico de caracteres em campos com data-char-counter
  document.querySelectorAll('[data-char-counter]').forEach((counter) => {
    const targetId = counter.dataset.charCounter;
    const field = document.getElementById(targetId);
    if (!field) return;
    const max = Number(field.getAttribute('maxlength')) || 0;
    const updateCounter = () => {
      const len = field.value.length;
      counter.textContent = max ? `${len} / ${max}` : String(len);
      counter.style.color = max && len >= max ? 'var(--orange-600)' : 'var(--text-muted)';
    };
    field.addEventListener('input', updateCounter);
    updateCounter();
  });

  // PWA: registro do Service Worker e botão "Instalar App"
  if ('serviceWorker' in navigator && !window.location.pathname.includes('/admin')) {
    window.addEventListener('load', () => {
      const swUrl = `${basePath || ''}/sw.js`;
      navigator.serviceWorker.register(swUrl).catch(() => {});
    });
  }

  let deferredInstallPrompt = null;
  const installBtn = document.getElementById('pwa-install-btn');

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
    if (installBtn) {
      installBtn.style.display = 'inline-flex';
    }
  });

  installBtn?.addEventListener('click', async () => {
    if (!deferredInstallPrompt) return;
    deferredInstallPrompt.prompt();
    const choice = await deferredInstallPrompt.userChoice;
    if (choice?.outcome === 'accepted') {
      showToast('PetFinder instalado com sucesso!');
    }
    deferredInstallPrompt = null;
    installBtn.style.display = 'none';
  });

  window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    if (installBtn) {
      installBtn.style.display = 'none';
    }
  });
})();
