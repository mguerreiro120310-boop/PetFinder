<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireLogin('auth.php?tab=login');
$errors = [];

$old = [
    'nome' => '',
    'especie' => 'Cachorro',
    'raca' => '',
    'cor' => '',
    'porte' => 'Médio',
    'localizacao' => '',
    'data_desaparecimento' => date('Y-m-d'),
    'descricao' => '',
    'contato' => $user['telefone'],
    'oferece_recompensa' => '0',
    'recompensa_valor' => '',
    'recompensa_detalhes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sessão inválida. Recarregue a página e tente novamente.';
    } else {
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $especie = (string) ($_POST['especie'] ?? '');
        $raca = trim((string) ($_POST['raca'] ?? ''));
        $cor = trim((string) ($_POST['cor'] ?? ''));
        $porte = (string) ($_POST['porte'] ?? '');
        $localizacao = trim((string) ($_POST['localizacao'] ?? ''));
        $dataDesap = trim((string) ($_POST['data_desaparecimento'] ?? ''));
        $descricao = trim((string) ($_POST['descricao'] ?? ''));
        $contato = trim((string) ($_POST['contato'] ?? ''));
        $ofereceRecompensa = ($_POST['oferece_recompensa'] ?? '0') === '1';
        $recompensaValor = trim((string) ($_POST['recompensa_valor'] ?? ''));
        $recompensaDetalhes = trim((string) ($_POST['recompensa_detalhes'] ?? ''));

        $old = [
            'nome' => $nome,
            'especie' => $especie,
            'raca' => $raca,
            'cor' => $cor,
            'porte' => $porte,
            'localizacao' => $localizacao,
            'data_desaparecimento' => $dataDesap,
            'descricao' => $descricao,
            'contato' => $contato,
            'oferece_recompensa' => $ofereceRecompensa ? '1' : '0',
            'recompensa_valor' => $recompensaValor,
            'recompensa_detalhes' => $recompensaDetalhes,
        ];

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
        $contatoDigits = preg_replace('/\D+/', '', $contato) ?? '';
        if (strlen($contatoDigits) < 10 || strlen($contatoDigits) > 11 || mb_strlen($contato, 'UTF-8') > PF_LIMITS['user_phone_max']) {
            $errors[] = 'Informe um telefone de contato válido com DDD (10 ou 11 dígitos).';
        }
        if ($ofereceRecompensa) {
            if ($err = validateCharLength($recompensaValor, PF_LIMITS['reward_value_min'], PF_LIMITS['reward_value_max'], 'O valor da recompensa')) {
                $errors[] = $err;
            }
            if ($recompensaDetalhes !== '' && ($err = validateCharLength($recompensaDetalhes, 1, PF_LIMITS['reward_details_max'], 'Os detalhes da recompensa'))) {
                $errors[] = $err;
            }
        }

        // Validação e upload da foto
        $fotoRelPath = '';
        if (empty($_FILES['foto']) || ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Envie uma foto principal do animal.';
        } else {
            $file = $_FILES['foto'];
            if ($file['size'] > 5 * 1024 * 1024) {
                $errors[] = 'A imagem deve ter no máximo 5 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif',
                ];
                if (!isset($allowed[$mime])) {
                    $errors[] = 'Formato inválido. Use JPG, PNG, WEBP ou GIF.';
                } elseif (!$errors) {
                    $ext = $allowed[$mime];
                    $fileName = 'pet_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $targetDir = __DIR__ . '/uploads/pets';
                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0775, true);
                    }
                    $destPath = $targetDir . '/' . $fileName;
                    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                        $errors[] = 'Não foi possível salvar a imagem no servidor.';
                    } else {
                        $fotoRelPath = 'uploads/pets/' . $fileName;
                    }
                }
            }
        }

        if (!$errors && $fotoRelPath !== '') {
            $pdo = getPDO();
            $pdo->beginTransaction();
            try {
                $stmtAnimal = $pdo->prepare(
                    'INSERT INTO animais (id_usuario, nome, especie, raca, cor, porte, foto, descricao)
                     VALUES (:uid, :nome, :especie, :raca, :cor, :porte, :foto, :descricao)'
                );
                $stmtAnimal->execute([
                    ':uid' => (int) $user['id_usuario'],
                    ':nome' => $nome,
                    ':especie' => $especie,
                    ':raca' => $raca,
                    ':cor' => $cor,
                    ':porte' => $porte,
                    ':foto' => $fotoRelPath,
                    ':descricao' => $descricao,
                ]);
                $animalId = (int) $pdo->lastInsertId();

                $stmtPub = $pdo->prepare(
                    'INSERT INTO publicacoes (id_animal, localizacao, contato, data_desaparecimento, status, oferece_recompensa, recompensa_valor, recompensa_detalhes)
                     VALUES (:aid, :loc, :contato, :data_desap, :status, :rec, :rec_val, :rec_det)'
                );
                $stmtPub->execute([
                    ':aid' => $animalId,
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

                setFlash('success', "Alerta para {$nome} publicado no feed! Compartilhe com seus contatos.");
                header('Location: ' . baseUrl("publicacao.php?id={$pubId}"));
                exit;
            } catch (Throwable $e) {
                $pdo->rollBack();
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
    <h1 style="margin:10px 0 6px;font-size:1.7rem;">Cadastrar animal perdido</h1>
    <p style="margin:0;color:var(--text-muted);">
      Preencha os detalhes abaixo com o máximo de informações para ajudar a comunidade a identificar seu pet.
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

    <div class="form-group">
      <label class="form-label" for="pet-photo-input">Foto principal do animal *</label>
      <label class="upload-dropzone" for="pet-photo-input">
        <div style="font-weight:700;color:var(--green-700);">Clique para escolher uma foto</div>
        <div id="pet-photo-hint" style="font-size:0.84rem;color:var(--text-muted);margin-top:4px;">
          JPG, PNG ou WEBP até 5 MB
        </div>
        <img id="pet-photo-preview" class="upload-preview" alt="Pré-visualização da foto do animal">
      </label>
      <input id="pet-photo-input" type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;" required>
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

    <div class="form-grid form-grid-2">
      <div class="form-group">
        <label class="form-label" for="pet-local">Localização (Cidade e bairro) *</label>
        <input class="form-control" id="pet-local" type="text" name="localizacao" minlength="<?= PF_LIMITS['pet_location_min'] ?>" maxlength="<?= PF_LIMITS['pet_location_max'] ?>" value="<?= e($old['localizacao']) ?>" placeholder="Ex.: Cacoal - RO (Centro)" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="pet-contato">Telefone para contato * <span style="font-weight:500;color:var(--text-muted);">(protegido)</span></label>
        <input class="form-control" id="pet-contato" type="text" name="contato" maxlength="<?= PF_LIMITS['user_phone_max'] ?>" data-phone-mask value="<?= e($old['contato']) ?>" placeholder="(69) 99999-9999" required>
      </div>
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
        <div class="tab-switch" style="margin:0;min-width:230px;background:#fef3c7;">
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
