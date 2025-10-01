<?php
require_once 'db.php';
require_once 'helpers.php'; 
$page_title = 'Meu Painel - AdoPET';

include 'templates/header.php';

if (!isset($_SESSION['user_id'])) {
    set_flash_message('Por favor, faça login para acessar esta página.', 'warning');
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$conn = get_db_connection();

// Buscando o perfil do usuário (id_usuario e id_tipo_usuario são as chaves corretas)
$sql_perfil = "
    SELECT u.*, tu.descricao AS tipo_usuario 
    FROM usuarios u
    JOIN tipo_usuario tu ON u.id_tipo_usuario = tu.id_tipo_usuario
    WHERE u.id_usuario = ? 
";
$stmt_perfil = $conn->prepare($sql_perfil);
$stmt_perfil->bind_param("i", $user_id);
$stmt_perfil->execute();
$perfil_usuario = $stmt_perfil->get_result()->fetch_assoc();
$stmt_perfil->close();

$user_type = $perfil_usuario['tipo_usuario'] ?? 'Visitante'; 

$telefone = $perfil_usuario['telefone'] ?? 'Não informado';
$endereco = $perfil_usuario['endereco'] ?? 'Não informado';

$meus_animais = [];
$interesses_recebidos = [];
$meus_interesses_enviados = [];

if ($user_type == 'ONG' || $user_type == 'Pessoa Fisica') {
    $stmt_animais = $conn->prepare("
        SELECT a.*, e.nome AS nome_especie 
        FROM animais a
        JOIN especies e ON a.id_especie = e.id_especie
        WHERE a.id_usuario = ? 
        ORDER BY a.data_cadastro DESC
    ");
    $stmt_animais->bind_param("i", $user_id);
    $stmt_animais->execute();
    $meus_animais = $stmt_animais->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_animais->close();

    $sql_interesses = "
        SELECT ia.*, a.nome as nome_animal, u.nome as nome_interessado, u.email as email_interessado, 
        (SELECT CONCAT(ddd, ' ', numero) FROM telefones WHERE id_usuario = u.id_usuario LIMIT 1) as telefone_interessado
        FROM interesses_adocao ia
        JOIN animais a ON ia.id_animal = a.id_animais
        JOIN usuarios u ON ia.id_interessado = u.id_usuario
        WHERE a.id_usuario = ?
        ORDER BY ia.data_interesse DESC";
    $stmt_interesses = $conn->prepare($sql_interesses);
    $stmt_interesses->bind_param("i", $user_id);
    $stmt_interesses->execute();
    $interesses_recebidos = $stmt_interesses->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_interesses->close();
}

if ($user_type == 'Pessoa Fisica') {
    $sql_enviados = "
        SELECT ia.*, a.nome as nome_animal, a.id_animais as id_animal, u.nome as nome_doador
        FROM interesses_adocao ia
        JOIN animais a ON ia.id_animal = a.id_animais
        JOIN usuarios u ON a.id_usuario = u.id_usuario
        WHERE ia.id_interessado = ?
        ORDER BY ia.data_interesse DESC";
    $stmt_enviados = $conn->prepare($sql_enviados);
    $stmt_enviados->bind_param("i", $user_id);
    $stmt_enviados->execute();
    $meus_interesses_enviados = $stmt_enviados->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_enviados->close();
}

$conn->close();
?>

<section class="dashboard">
    <h1>Olá, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</h1>

    <div class="profile-info-summary">
        <p><strong>Tipo de Usuário:</strong> <?php echo htmlspecialchars($user_type); ?></p>
        <p><strong>E-mail:</strong> <?php echo htmlspecialchars($perfil_usuario['email']); ?></p>
        <p><strong>Telefone:</strong> <?php echo htmlspecialchars($telefone ?: 'Não informado'); ?></p>
        <p><strong>Endereço:</strong> <?php echo htmlspecialchars($endereco ?: 'Não informado'); ?></p>
        <?php if ($user_type == 'ONG'): ?>
            <p><strong>Descrição da ONG:</strong> <?php echo htmlspecialchars($perfil_usuario['descricao'] ?: 'Não informada'); ?></p>
        <?php endif; ?>
        <a href="editar_perfil.php" class="btn-secondary">Editar Perfil</a>
    </div>

    <?php if ($user_type == 'ONG' || $user_type == 'Pessoa Fisica'): ?>
        <hr>
        <h2>Meus Animais Cadastrados</h2>
        <div class="dashboard-actions">
            <a href="adicionar_animal.php" class="btn-primary">Adicionar Novo Animal</a>
        </div>
        <div class="galeria-animais">
            <?php if (!empty($meus_animais)): ?>
                <?php foreach ($meus_animais as $animal): 
                    $is_adotado = ($animal['status'] === 'Adotado');
                ?>
                    <div class="animal-card <?php echo $is_adotado ? 'card-adotado' : ''; ?>">
                        <img src="uploads/<?php echo htmlspecialchars($animal['foto_url']); ?>" alt="Foto do <?php echo htmlspecialchars($animal['nome']); ?>">
                        <h3><?php echo htmlspecialchars($animal['nome']); ?></h3>
                        <p>
                          <?php echo htmlspecialchars($animal['nome_especie']); ?> 
                            - 
                            <?php echo $is_adotado 
                                ? '<span class="status-badge status-adotado">Adotado</span>' 
                                : '<span class="status-badge status-disponivel">Disponível</span>'; 
                            ?>
                        </p>
                        <div class="card-actions">
                            <a href="animal_detalhes.php?id=<?php echo $animal['id_animais']; ?>" class="btn-small btn-secondary">Ver</a>
                            <a href="editar_animal.php?id=<?php echo $animal['id_animais']; ?>" class="btn-small btn-edit">Editar</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="info-message">Você ainda não cadastrou nenhum animal.</p>
            <?php endif; ?>
        </div>

        <hr>
        <h2>Interesses Recebidos</h2>
        <?php if (!empty($interesses_recebidos)): ?>
            <div class="interesses-lista">
                <?php foreach ($interesses_recebidos as $interesse): ?>
                    <div class="interesse-card interesse-status-<?php echo strtolower(str_replace(' ', '_', $interesse['status'])); ?>">
                        <h4>Interesse em "<?php echo htmlspecialchars($interesse['nome_animal']); ?>"</h4>
                        <p><strong>De:</strong> <?php echo htmlspecialchars($interesse['nome_interessado']); ?> (<?php echo htmlspecialchars($interesse['email_interessado']); ?>)</p>
                        <p><strong>Telefone:</strong> <?php echo htmlspecialchars($interesse['telefone_interessado'] ?: 'Não informado'); ?></p>
                        <p><strong>Status:</strong> <span class="status-badge status-<?php echo strtolower(str_replace(' ', '_', $interesse['status'])); ?>"><?php echo htmlspecialchars($interesse['status']); ?></span></p>
                        <p><strong>Mensagem:</strong> <?php echo nl2br(htmlspecialchars($interesse['mensagem_interessado'] ?: 'Nenhuma mensagem.')); ?></p>
                        
                        <?php if ($interesse['status'] == 'Pendente'): ?>
                        <div class="interest-actions">
                            <form action="gerenciar_interesse.php" method="POST" style="display:inline-block;">
                                <?php csrf_input_field(); ?>
                                <input type="hidden" name="interesse_id" value="<?php echo $interesse['id']; ?>">
                                <input type="hidden" name="action" value="aprovar">
                                <button type="submit" class="btn-small btn-approve">Aprovar</button>
                            </form>
                            <form action="gerenciar_interesse.php" method="POST" style="display:inline-block;">
                                <?php csrf_input_field(); ?>
                                <input type="hidden" name="interesse_id" value="<?php echo $interesse['id']; ?>">
                                <input type="hidden" name="action" value="rejeitar">
                                <button type="submit" class="btn-small btn-reject">Rejeitar</button>
                            </form>
                        </div>
                        <?php elseif ($interesse['status'] == 'Aprovado'): ?>
                            <form action="gerenciar_interesse.php" method="POST">
                                 <?php csrf_input_field(); ?>
                                 <input type="hidden" name="interesse_id" value="<?php echo $interesse['id']; ?>">
                                 <input type="hidden" name="action" value="marcar_adotado">
                                 <button type="submit" class="btn-small btn-adopt">Marcar como Adotado</button>
                             </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="info-message">Nenhum interesse recebido ainda.</p>
        <?php endif; ?>

    <?php endif; ?>

    <?php if ($user_type == 'Pessoa Fisica'): ?>
        <hr>
        <h2>Meus Interesses Enviados</h2>
        <?php if (!empty($meus_interesses_enviados)): ?>
            <div class="interesses-lista">
                <?php foreach ($meus_interesses_enviados as $interesse): ?>
                    <div class="interesse-card interesse-status-<?php echo strtolower(str_replace(' ', '_', $interesse['status'])); ?>">
                        <h4>Interesse em "<?php echo htmlspecialchars($interesse['nome_animal']); ?>"</h4>
                        <p><strong>Doador:</strong> <?php echo htmlspecialchars($interesse['nome_doador']); ?></p>
                        <p><strong>Seu Status:</strong> <span class="status-badge status-<?php echo strtolower(str_replace(' ', '_', $interesse['status'])); ?>"><?php echo htmlspecialchars($interesse['status']); ?></span></p>
                        <p><strong>Sua Mensagem:</strong> <?php echo nl2br(htmlspecialchars($interesse['mensagem_interessado'] ?: 'Nenhuma mensagem.')); ?></p>
                        <a href="animal_detalhes.php?id=<?php echo $interesse['id_animal']; ?>" class="btn-small btn-secondary">Ver Animal</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="info-message">Você ainda não manifestou interesse em nenhum animal.</p>
        <?php endif; ?>
    <?php endif; ?>

</section>

<?php include 'templates/footer.php'; ?>