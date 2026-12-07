<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header('Location: ' . baseUrl('feed.php'));
    exit;
}

$activeTab = ($_GET['tab'] ?? 'login') === 'cadastro' ? 'cadastro' : 'login';
$errors = [];
$old = [
    'nome' => '',
    'email' => '',
    'telefone' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sessão inválida. Recarregue a página e tente novamente.';
    } else {
        $action = $_POST['action'] ?? 'login';
        $pdo = getPDO();

        if ($action === 'cadastro') {
            $activeTab = 'cadastro';
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
            $telefone = trim((string) ($_POST['telefone'] ?? ''));
            $senha = (string) ($_POST['senha'] ?? '');
            $confirmar = (string) ($_POST['confirmar_senha'] ?? '');

            $old = ['nome' => $nome, 'email' => $email, 'telefone' => $telefone];

            if ($err = validateCharLength($nome, PF_LIMITS['user_name_min'], PF_LIMITS['user_name_max'], 'O nome completo')) {
                $errors[] = $err;
            }
            if ($err = validateCharLength($email, PF_LIMITS['user_email_min'], PF_LIMITS['user_email_max'], 'O e-mail')) {
                $errors[] = $err;
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Informe um endereço de e-mail válido.';
            }
            $telDigits = preg_replace('/\D+/', '', $telefone) ?? '';
            if (strlen($telDigits) < 10 || strlen($telDigits) > 11 || mb_strlen($telefone, 'UTF-8') > PF_LIMITS['user_phone_max']) {
                $errors[] = 'Informe um telefone com DDD válido (10 ou 11 dígitos).';
            }
            if ($err = validateCharLength($senha, PF_LIMITS['user_pass_min'], PF_LIMITS['user_pass_max'], 'A senha')) {
                $errors[] = $err;
            }
            if ($senha !== $confirmar) {
                $errors[] = 'A confirmação de senha não confere.';
            }

            if (!$errors) {
                $check = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE email = :email LIMIT 1');
                $check->execute([':email' => $email]);
                if ($check->fetchColumn()) {
                    $errors[] = 'Já existe uma conta cadastrada com este e-mail.';
                } else {
                    $hash = hashPassword($senha);
                    $telefoneCifrado = encryptSensitive($telefone);
                    $ins = $pdo->prepare(
                        'INSERT INTO usuarios (nome, email, senha, telefone)
                         VALUES (:nome, :email, :senha, :telefone)'
                    );
                    $ins->execute([
                        ':nome' => $nome,
                        ':email' => $email,
                        ':senha' => $hash,
                        ':telefone' => $telefoneCifrado,
                    ]);
                    loginUser((int) $pdo->lastInsertId());
                    setFlash('success', 'Conta criada com sucesso! Bem-vindo(a) ao PetFinder.');
                    header('Location: ' . baseUrl('feed.php'));
                    exit;
                }
            }
        } else {
            $activeTab = 'login';
            $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
            $senha = (string) ($_POST['senha'] ?? '');
            $old['email'] = $email;

            $attemptState = $_SESSION['login_attempts'] ?? ['count' => 0, 'locked_until' => 0];
            if (($attemptState['locked_until'] ?? 0) > time()) {
                $wait = $attemptState['locked_until'] - time();
                $errors[] = "Muitas tentativas de login. Aguarde {$wait} segundos para tentar novamente.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $senha === '') {
                $errors[] = 'Preencha seu e-mail e senha para entrar.';
            } elseif (mb_strlen($email, 'UTF-8') > PF_LIMITS['user_email_max'] || mb_strlen($senha, 'UTF-8') > PF_LIMITS['user_pass_max']) {
                $errors[] = 'Credenciais excedem o limite máximo de caracteres.';
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id_usuario, nome, senha FROM usuarios WHERE email = :email LIMIT 1'
                );
                $stmt->execute([':email' => $email]);
                $userRow = $stmt->fetch();

                if (!$userRow || !password_verify($senha, $userRow['senha'])) {
                    $count = (int) ($attemptState['count'] ?? 0) + 1;
                    $_SESSION['login_attempts'] = [
                        'count' => $count,
                        'locked_until' => $count >= 5 ? time() + 60 : 0,
                    ];
                    $errors[] = 'E-mail ou senha incorretos.';
                } else {
                    unset($_SESSION['login_attempts']);
                    if (passwordNeedsUpgrade($userRow['senha'])) {
                        $pdo->prepare('UPDATE usuarios SET senha = :s WHERE id_usuario = :id')->execute([
                            ':s' => hashPassword($senha),
                            ':id' => (int) $userRow['id_usuario'],
                        ]);
                    }
                    loginUser((int) $userRow['id_usuario']);
                    setFlash('success', 'Olá, ' . $userRow['nome'] . '! Bom ter você de volta.');
                    header('Location: ' . baseUrl('feed.php'));
                    exit;
                }
            }
        }
    }
}

$currentPage = 'auth.php';
$pageTitle = 'Entrar ou Cadastrar-se — PetFinder';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container">
  <div class="auth-wrapper">
    <div class="card">
      <div style="text-align:center;margin-bottom:20px;">
        <h1 style="margin:0 0 6px;font-size:1.55rem;">Acesse sua conta PetFinder</h1>
        <p style="margin:0;color:var(--text-muted);font-size:0.92rem;">
          Publique alertas de animais perdidos, comente pistas e ajude tutores.
        </p>
      </div>

      <div class="tab-switch" role="tablist">
        <button type="button" class="tab-btn <?= $activeTab === 'login' ? 'active' : '' ?>" data-auth-tab="login">Entrar</button>
        <button type="button" class="tab-btn <?= $activeTab === 'cadastro' ? 'active' : '' ?>" data-auth-tab="cadastro">Criar conta</button>
      </div>

      <?php if ($errors): ?>
        <div class="alert alert-error" style="margin-bottom:16px;flex-direction:column;align-items:flex-start;">
          <?php foreach ($errors as $err): ?>
            <div>• <?= e($err) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Formulário de Login -->
      <form id="form-login" method="POST" action="<?= e(baseUrl('auth.php?tab=login')) ?>" style="<?= $activeTab === 'login' ? '' : 'display:none;' ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="action" value="login">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="login-email">E-mail</label>
            <input class="form-control" id="login-email" type="email" name="email" maxlength="<?= PF_LIMITS['user_email_max'] ?>" value="<?= e($old['email']) ?>" placeholder="seu@email.com" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="login-senha">Senha</label>
            <input class="form-control" id="login-senha" type="password" name="senha" minlength="<?= PF_LIMITS['user_pass_min'] ?>" maxlength="<?= PF_LIMITS['user_pass_max'] ?>" placeholder="Sua senha" required>
          </div>
          <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">Entrar na conta</button>
        </div>

        <div style="margin-top:16px;padding:12px;border-radius:12px;background:var(--green-50);border:1px solid var(--green-100);font-size:0.83rem;color:var(--green-900);">
          <strong>Conta de teste:</strong> <code>maria@petfinder.local</code> • senha: <code>123456</code>
        </div>
      </form>

      <!-- Formulário de Cadastro -->
      <form id="form-cadastro" method="POST" action="<?= e(baseUrl('auth.php?tab=cadastro')) ?>" style="<?= $activeTab === 'cadastro' ? '' : 'display:none;' ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="action" value="cadastro">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="cad-nome">Nome completo <span style="font-weight:500;color:var(--text-muted);">(3–<?= PF_LIMITS['user_name_max'] ?> car.)</span></label>
            <input class="form-control" id="cad-nome" type="text" name="nome" minlength="<?= PF_LIMITS['user_name_min'] ?>" maxlength="<?= PF_LIMITS['user_name_max'] ?>" value="<?= e($old['nome']) ?>" placeholder="Ex.: Maria Oliveira" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="cad-email">E-mail</label>
            <input class="form-control" id="cad-email" type="email" name="email" minlength="<?= PF_LIMITS['user_email_min'] ?>" maxlength="<?= PF_LIMITS['user_email_max'] ?>" value="<?= e($old['email']) ?>" placeholder="maria@email.com" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="cad-tel">Telefone / WhatsApp <span style="font-weight:500;color:var(--text-muted);">(criptografado no banco)</span></label>
            <input class="form-control" id="cad-tel" type="text" name="telefone" maxlength="<?= PF_LIMITS['user_phone_max'] ?>" data-phone-mask value="<?= e($old['telefone']) ?>" placeholder="(69) 99999-9999" required>
          </div>
          <div class="form-grid form-grid-2">
            <div class="form-group">
              <label class="form-label" for="cad-senha">Senha</label>
              <input class="form-control" id="cad-senha" type="password" name="senha" minlength="<?= PF_LIMITS['user_pass_min'] ?>" maxlength="<?= PF_LIMITS['user_pass_max'] ?>" placeholder="6 a 72 caracteres" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="cad-confirmar">Confirmar senha</label>
              <input class="form-control" id="cad-confirmar" type="password" name="confirmar_senha" minlength="<?= PF_LIMITS['user_pass_min'] ?>" maxlength="<?= PF_LIMITS['user_pass_max'] ?>" placeholder="Repita a senha" required>
            </div>
          </div>
          <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">Criar minha conta</button>
        </div>
      </form>
    </div>
  </div>
</main>

<script>
  document.querySelectorAll('[data-auth-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const tab = btn.dataset.authTab;
      document.querySelectorAll('[data-auth-tab]').forEach((b) => b.classList.toggle('active', b === btn));
      document.getElementById('form-login').style.display = tab === 'login' ? '' : 'none';
      document.getElementById('form-cadastro').style.display = tab === 'cadastro' ? '' : 'none';
    });
  });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
