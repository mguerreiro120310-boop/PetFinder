<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
$errors = [];

$old = [
    'tutor_nome' => $user['nome'] ?? '',
    'contato' => $user['telefone'] ?? '',
    'nome' => '',
    'especie' => 'Cachorro',
    'raca' => '',
    'cor' => '',
    'porte' => 'Médio',
    'localizacao' => '',
    'data_desaparecimento' => date('Y-m-d'),
    'descricao' => '',
    'oferece_recompensa' => '0',
    'recompensa_valor' => '',
    'recompensa_detalhes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sessão inválida. Recarregue a página e tente novamente.';
    } else {
        $tutorNome = trim((string) ($_POST['tutor_nome'] ?? ($user['nome'] ?? '')));
        $contato = trim((string) ($_POST['contato'] ?? ''));
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $especie = (string) ($_POST['especie'] ?? '');
        $raca = trim((string) ($_POST['raca'] ?? ''));
        $cor = trim((string) ($_POST['cor'] ?? ''));
        $porte = (string) ($_POST['porte'] ?? '');
        $localizacao = trim((string) ($_POST['localizacao'] ?? ''));
        $dataDesap = trim((string) ($_POST['data_desaparecimento'] ?? ''));
        $descricao = trim((string) ($_POST['descricao'] ?? ''));
        $ofereceRecompensa = ($_POST['oferece_recompensa'] ?? '0') === '1';
        $recompensaValor = trim((string) ($_POST['recompensa_valor'] ?? ''));
        $recompensaDetalhes = trim((string) ($_POST['recompensa_detalhes'] ?? ''));

        $old = [
            'tutor_nome' => $tutorNome,
            'contato' => $contato,
            'nome' => $nome,
            'especie' => $especie,
            'raca' => $raca,
            'cor' => $cor,
            'porte' => $porte,
            'localizacao' => $localizacao,
            'data_desaparecimento' => $dataDesap,
            'descricao' => $descricao,
            'oferece_recompensa' => $ofereceRecompensa ? '1' : '0',
            'recompensa_valor' => $recompensaValor,
            'recompensa_detalhes' => $recompensaDetalhes,
        ];

        if ($err = validateCharLength($tutorNome, PF_LIMITS['user_name_min'], PF_LIMITS['user_name_max'], 'Seu nome')) {
            $errors[] = $err;
        }
        $contatoDigits = preg_replace('/\D+/', '', $contato) ?? '';
        if (strlen($contatoDigits) < 10 || strlen($contatoDigits) > 11 || mb_strlen($contato, 'UTF-8') > PF_LIMITS['user_phone_max']) {
            $errors[] = 'Informe um telefone de contato válido com DDD (10 ou 11 dígitos).';
        }
        if ($err = validateCharLength($nome, PF_LIMITS['pet_name_min'], PF_LIMITS['pet_name_max'], 'O nome do animal')) {
            $errors[] = $err;
        }
        if (!in_array($especie, ['Cachorro', 'Gato', 'Outro'], true)) {
            $errors[] = 'Selecione uma espécie válida.';
        }
        if ($raca === '') {
            $raca = 'Sem Raça Definida (SRD)';
        } elseif ($err = validateCharLength($raca, 1, PF_LIMITS['pet_breed_max'], 'A raça')) {
            $errors[] = $err;
        }
        if ($err = validateCharLength($cor, PF_LIMITS['pet_color_min'], PF_LIMITS['pet_color_max'], 'A cor predominante')) {
            $errors[] = $err;
        }
        if (!in_array($porte, ['Pequeno', 'Médio', 'Grande'], true)) {
            $errors[] = 'Selecione um porte válido.';
        }
        if ($err = validateCharLength($localizacao, PF_LIMITS['pet_location_min'], PF_LIMITS['pet_location_max'], 'A localização')) {
            $errors[] = $err;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataDesap)) {
            $errors[] = 'Informe uma data de desaparecimento válida.';
        }
        if ($err = validateCharLength($descricao, PF_LIMITS['pet_desc_min'], PF_LIMITS['pet_desc_max'], 'A descrição')) {
            $errors[] = $err;
        }
        if ($ofereceRecompensa) {
            if ($err = validateCharLength($recompensaValor, PF_LIMITS['reward_value_min'], PF_LIMITS['reward_value_max'], 'O valor da recompensa')) {
                $errors[] = $err;
            }
            if ($recompensaDetalhes !== '' && ($err = validateCharLength($recompensaDetalhes, 1, PF_LIMITS['reward_details_max'], 'Os detalhes da recompensa'))) {
                $errors[] = $err;
            }
        }

        // Validação de 1 a 3 fotos (armazenadas no banco para funcionar no Render sem disco)
        $uploadedPhotos = [];
        $files = $_FILES['fotos'] ?? null;

        if (!$files || !isset($files['name']) || !is_array($files['name'])) {
            $errors[] = 'Envie pelo menos 1 foto do animal (máximo 3 fotos).';
        } else {
            $validIndexes = [];
            foreach ($files['error'] as $idx => $errCode) {
                if ($errCode !== UPLOAD_ERR_NO_FILE) {
                    $validIndexes[] = $idx;
                }
            }

            if (count($validIndexes) === 0) {
                $errors[] = 'Envie pelo menos 1 foto do animal (máximo 3 fotos).';
            } elseif (count($validIndexes) > 3) {
                $errors[] = 'Você pode enviar no máximo 3 fotos por animal.';
            } else {
                $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                $finfo = new finfo(FILEINFO_MIME_TYPE);

                foreach ($validIndexes as $pos => $idx) {
                    $errCode = (int) ($files['error'][$idx] ?? UPLOAD_ERR_NO_FILE);
                    $size = (int) ($files['size'][$idx] ?? 0);
                    $tmpName = (string) ($files['tmp_name'][$idx] ?? '');
                    $num = $pos + 1;

                    if ($errCode !== UPLOAD_ERR_OK || $tmpName === '' || !is_uploaded_file($tmpName)) {
                        $errors[] = "Erro ao enviar a foto #{$num}. Tente novamente.";
                        continue;
                    }
                    if ($size > 5 * 1024 * 1024) {
                        $errors[] = "A foto #{$num} excede o limite de 5 MB.";
                        continue;
                    }
                    $mime = (string) $finfo->file($tmpName);
                    if (!in_array($mime, $allowedMimes, true)) {
                        $errors[] = "A foto #{$num} tem formato inválido. Use JPG, PNG, WEBP ou GIF.";
                        continue;
                    }

                    if (!$errors) {
                        $processed = compressImageForDb($tmpName, $mime);
                        if ($processed['data'] === '') {
                            $errors[] = "Não foi possível processar a foto #{$num}.";
                        } else {
                            $uploadedPhotos[] = [
                                'ordem' => $num,
                                'mime' => $processed['mime'],
                                'data' => $processed['data'],
                            ];
                        }
                    }
                }
            }
        }

        if (!$errors && $uploadedPhotos) {
            $pdo = getPDO();
            $pdo->beginTransaction();
            try {
                $stmtAnimal = $pdo->prepare(
                    'INSERT INTO animais (id_usuario, nome, especie, raca, cor, porte, foto, descricao)
                     VALUES (:uid, :nome, :especie, :raca, :cor, :porte, :foto, :descricao)'
                );
                $stmtAnimal->execute([
                    ':uid' => $user ? (int) $user['id_usuario'] : null,
                    ':nome' => $nome,
                    ':especie' => $especie,
                    ':raca' => $raca,
                    ':cor' => $cor,
                    ':porte' => $porte,
                    ':foto' => 'foto.php?id=0',
                    ':descricao' => $descricao,
                ]);
                $animalId = (int) $pdo->lastInsertId();

                $stmtFoto = $pdo->prepare(
                    'INSERT INTO animal_fotos (id_animal, ordem, mime_type, dados)
                     VALUES (:aid, :ordem, :mime, :dados)'
                );
                $firstFotoId = 0;
                foreach ($uploadedPhotos as $photo) {
                    $stmtFoto->bindValue(':aid', $animalId, PDO::PARAM_INT);
                    $stmtFoto->bindValue(':ordem', $photo['ordem'], PDO::PARAM_INT);
                    $stmtFoto->bindValue(':mime', $photo['mime'], PDO::PARAM_STR);
                    $stmtFoto->bindValue(':dados', $photo['data'], PDO::PARAM_LOB);
                    $stmtFoto->execute();
                    if ($firstFotoId === 0) {
                        $firstFotoId = (int) $pdo->lastInsertId();
                    }
                }

                if ($firstFotoId > 0) {
                    $pdo->prepare('UPDATE animais SET foto = :foto WHERE id_animal = :aid')
                        ->execute([':foto' => 'foto.php?id=' . $firstFotoId, ':aid' => $animalId]);
                }

                $stmtPub = $pdo->prepare(
                    'INSERT INTO publicacoes (id_animal, tutor_nome, localizacao, contato, data_desaparecimento, status, oferece_recompensa, recompensa_valor, recompensa_detalhes)
                     VALUES (:aid, :tutor_nome, :loc, :contato, :data_desap, :status, :rec, :rec_val, :rec_det)'
                );
                $stmtPub->execute([
                    ':aid' => $animalId,
                    ':tutor_nome' => $tutorNome,
                    ':loc' => $localizacao,
                    ':contato' => encryptSensitive($contato),
                    ':data_desap' => $dataDesap,
                    ':status' => 'perdido',
                    ':rec' => $ofereceRecompensa ? 1 : 0,
                    ':rec_val' => $ofereceRecompensa ? $recompensaValor : null,
                    ':rec_det' => ($ofereceRecompensa && $recompensaDetalhes !== '') ? $recompensaDetalhes : null,
                ]);
                $pubId = (int) $pdo->lastInsertId();
                $pdo->commit();

                if (!$user) {
                    registerGuestPublication($pubId);
                }

                setFlash('success', "Alerta para {$nome} publicado no feed! Compartilhe com seus contatos.");
                header('Location: ' . baseUrl("publicacao.php?id={$pubId}"));
                exit;
            } catch (Throwable $e) {
                $pdo->rollBack();
                error_log('[PetFinder] Erro ao publicar animal: ' . $e->getMessage());
                $errors[] = 'Erro ao salvar publicação no banco de dados.';
            }
        }
    }
}

$currentPage = 'cadastrar_animal.php';
$pageTitle = 'Cadastrar Animal Perdido — PetFinder';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container container-narrow" style="padding: 28px 18px 60px;">
  <div style="margin-bottom:20px;">
    <span class="badge badge-lost"><span class="badge-dot"></span>Novo alerta de desaparecimento</span>
    <h1 style="margin:10px 0 6px;font-size:1.7rem;">Publicar animal perdido</h1>
    <p style="margin:0;color:var(--text-muted);">
      Não precisa criar conta para publicar: informe seu nome, telefone, os dados do animal e até 3 fotos.
    </p>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-error" style="margin-bottom:18px;flex-direction:column;align-items:flex-start;">
      <?php foreach ($errors as $err): ?>
        <div>• <?= e($err) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form class="card form-grid" method="POST" action="<?= e(baseUrl('cadastrar_animal.php')) ?>" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

    <!-- Seus dados (sem precisar de login) -->
    <div style="background:var(--green-50);border:1px solid var(--green-100);border-radius:14px;padding:16px;">
      <div style="font-weight:800;color:var(--green-900);margin-bottom:10px;">Seus dados para contato</div>
      <div class="form-grid form-grid-2">
        <div class="form-group">
          <label class="form-label" for="tutor-nome">Seu nome *</label>
          <input class="form-control" id="tutor-nome" type="text" name="tutor_nome" minlength="<?= PF_LIMITS['user_name_min'] ?>" maxlength="<?= PF_LIMITS['user_name_max'] ?>" value="<?= e($old['tutor_nome']) ?>" placeholder="Ex.: Maria Oliveira" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="pet-contato">Seu telefone / WhatsApp * <span style="font-weight:500;color:var(--text-muted);">(protegido)</span></label>
          <input class="form-control" id="pet-contato" type="text" name="contato" maxlength="<?= PF_LIMITS['user_phone_max'] ?>" data-phone-mask value="<?= e($old['contato']) ?>" placeholder="(69) 99999-9999" required>
        </div>
      </div>
    </div>

    <!-- Upload de até 3 fotos -->
    <div class="form-group">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
        <label class="form-label" for="pet-photos-input">Fotos do animal * (1 a 3 fotos)</label>
        <span id="pet-photos-count" style="font-size:0.8rem;font-weight:700;color:var(--green-700);">0 / 3 fotos</span>
      </div>
      <label class="upload-dropzone" for="pet-photos-input">
        <div style="font-weight:700;color:var(--green-700);">Clique para escolher até 3 fotos</div>
        <div id="pet-photos-hint" style="font-size:0.84rem;color:var(--text-muted);margin-top:4px;">
          JPG, PNG ou WEBP até 5 MB cada (você pode selecionar até 3 imagens)
        </div>
        <div id="pet-photos-preview" class="upload-preview-grid"></div>
      </label>
      <input id="pet-photos-input" type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple style="display:none;" required>
    </div>

    <div class="form-grid form-grid-2">
      <div class="form-group">
        <label class="form-label" for="pet-nome">Nome do animal *</label>
        <input class="form-control" id="pet-nome" type="text" name="nome" minlength="<?= PF_LIMITS['pet_name_min'] ?>" maxlength="<?= PF_LIMITS['pet_name_max'] ?>" value="<?= e($old['nome']) ?>" placeholder="Ex.: Rex" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="pet-especie">Espécie *</label>
        <select class="form-control" id="pet-especie" name="especie" required>
          <?php foreach (['Cachorro', 'Gato', 'Outro'] as $opt): ?>
            <option value="<?= e($opt) ?>" <?= $old['especie'] === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-grid form-grid-2">
      <div class="form-group">
        <label class="form-label" for="pet-raca">Raça</label>
        <input class="form-control" id="pet-raca" type="text" name="raca" maxlength="<?= PF_LIMITS['pet_breed_max'] ?>" value="<?= e($old['raca']) ?>" placeholder="Raça ou Sem Raça Definida (SRD)">
      </div>
      <div class="form-group">
        <label class="form-label" for="pet-cor">Cor predominante *</label>
        <input class="form-control" id="pet-cor" type="text" name="cor" minlength="<?= PF_LIMITS['pet_color_min'] ?>" maxlength="<?= PF_LIMITS['pet_color_max'] ?>" value="<?= e($old['cor']) ?>" placeholder="Ex.: Caramelo, Preto e branco" required>
      </div>
    </div>

    <div class="form-grid form-grid-2">
      <div class="form-group">
        <label class="form-label" for="pet-porte">Porte *</label>
        <select class="form-control" id="pet-porte" name="porte" required>
          <?php foreach (['Pequeno', 'Médio', 'Grande'] as $pOpt): ?>
            <option value="<?= e($pOpt) ?>" <?= $old['porte'] === $pOpt ? 'selected' : '' ?>><?= e($pOpt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="pet-data">Data do desaparecimento *</label>
        <input class="form-control" id="pet-data" type="date" name="data_desaparecimento" max="<?= date('Y-m-d') ?>" value="<?= e($old['data_desaparecimento']) ?>" required>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label" for="pet-local">Localização (Cidade e bairro) *</label>
      <input class="form-control" id="pet-local" type="text" name="localizacao" minlength="<?= PF_LIMITS['pet_location_min'] ?>" maxlength="<?= PF_LIMITS['pet_location_max'] ?>" value="<?= e($old['localizacao']) ?>" placeholder="Ex.: Cacoal - RO (Centro)" required>
    </div>

    <div class="form-group">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
        <label class="form-label" for="pet-desc">Descrição e características *</label>
        <span style="font-size:0.78rem;color:var(--text-muted);" data-char-counter="pet-desc"><?= mb_strlen($old['descricao'], 'UTF-8') ?> / <?= PF_LIMITS['pet_desc_max'] ?></span>
      </div>
      <textarea class="form-control" id="pet-desc" name="descricao" minlength="<?= PF_LIMITS['pet_desc_min'] ?>" maxlength="<?= PF_LIMITS['pet_desc_max'] ?>" placeholder="Conte onde foi visto pela última vez, se usa coleira, comportamento, sinais particulares..." required><?= e($old['descricao']) ?></textarea>
    </div>

    <div style="border:1px solid #fde68a;background:#fffbeb;border-radius:14px;padding:16px;">
      <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;">
        <div>
          <div style="font-weight:800;color:#92400e;">Oferecer recompensa (opcional)</div>
          <div style="font-size:0.83rem;color:#78350f;">Incentive buscas oferecendo uma gratificação para quem encontrar o animal.</div>
        </div>
        <div class="tab-switch reward-tab-switch" style="margin:0;background:#fef3c7;">
          <button type="button" class="tab-btn <?= $old['oferece_recompensa'] !== '1' ? 'active' : '' ?>" data-cad-reward="0">Sem recompensa</button>
          <button type="button" class="tab-btn <?= $old['oferece_recompensa'] === '1' ? 'active' : '' ?>" data-cad-reward="1">Oferecer</button>
        </div>
      </div>
      <input type="hidden" id="cad-oferece-recompensa" name="oferece_recompensa" value="<?= e($old['oferece_recompensa']) ?>">

      <div id="cad-reward-fields" class="form-grid" style="<?= $old['oferece_recompensa'] === '1' ? '' : 'display:none;' ?>">
        <div class="form-group">
          <label class="form-label" for="cad-recompensa-valor">Valor ou tipo da recompensa *</label>
          <input class="form-control" id="cad-recompensa-valor" type="text" name="recompensa_valor" maxlength="<?= PF_LIMITS['reward_value_max'] ?>" value="<?= e($old['recompensa_valor']) ?>" placeholder="Ex.: R$ 300,00 ou A combinar">
        </div>
        <div class="form-group">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
            <label class="form-label" for="cad-recompensa-detalhes">Observações da recompensa</label>
            <span style="font-size:0.78rem;color:var(--text-muted);" data-char-counter="cad-recompensa-detalhes"><?= mb_strlen($old['recompensa_detalhes'], 'UTF-8') ?> / <?= PF_LIMITS['reward_details_max'] ?></span>
          </div>
          <input class="form-control" id="cad-recompensa-detalhes" type="text" name="recompensa_detalhes" maxlength="<?= PF_LIMITS['reward_details_max'] ?>" value="<?= e($old['recompensa_detalhes']) ?>" placeholder="Ex.: Pago na devolução segura do animal.">
        </div>
      </div>
    </div>

    <div style="display:flex;gap:12px;flex-wrap:wrap;justify-content:flex-end;">
      <a class="btn btn-outline" href="<?= e(baseUrl('feed.php')) ?>">Cancelar</a>
      <button type="submit" class="btn btn-orange btn-lg">Publicar alerta no feed</button>
    </div>
  </form>
</main>

<script>
  document.querySelectorAll('[data-cad-reward]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const enabled = btn.dataset.cadReward === '1';
      document.querySelectorAll('[data-cad-reward]').forEach((b) => b.classList.toggle('active', b === btn));
      document.getElementById('cad-oferece-recompensa').value = enabled ? '1' : '0';
      document.getElementById('cad-reward-fields').style.display = enabled ? '' : 'none';
      document.getElementById('cad-recompensa-valor').required = enabled;
    });
  });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
