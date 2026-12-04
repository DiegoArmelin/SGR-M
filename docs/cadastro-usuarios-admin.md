# Cadastro administrativo de usuários — SGR-M

## Objetivo
Permitir que somente o administrador liste e cadastre novos usuários do SGR-M, definindo nome, e-mail, senha inicial e perfil.

## Escopo implementado
- Acesso pela navegação **Administração → Usuários → Novo usuário**.
- Listagem paginada dos usuários já cadastrados com nome, e-mail, perfil e data de cadastro.
- Cadastro de usuários dos perfis `administrador`, `gestor` e `tecnico`.
- Validação de nome, e-mail único, perfil permitido e confirmação da senha com mínimo de 8 caracteres.
- Normalização do e-mail e armazenamento da senha por hash através do cast `hashed` do Model User.
- Proteção das rotas de listagem, formulário e gravação por `auth` e `perfil:administrador`; gestores, técnicos e visitantes não podem acessar nem gravar dados.

## Arquivos
- `app/Http/Controllers/UsuarioController.php`: `index()`, `create()` e `store()`.
- `resources/views/usuarios/index.blade.php`: lista paginada de usuários.
- `resources/views/usuarios/create.blade.php`: formulário com validações.
- `routes/web.php`: três rotas protegidas por perfil administrador.
- `resources/views/layouts/app.blade.php`: item Usuários dentro de Administração.
- `tests/Feature/CadastroUsuariosTest.php`: testes de permissões, cadastro, validações e hash.

## Limites do escopo
Esta entrega implementa **consulta/listagem e cadastro**; edição de perfil, redefinição de senha e exclusão/desativação de usuários não fazem parte desta etapa. O próprio sistema permanece sem autoinscrição pública.

## Verificação local
```bash
php artisan optimize:clear
php artisan route:list --path=usuarios
php artisan test --filter=CadastroUsuariosTest
php artisan test
```

Validar em `http://sgr-m.test/usuarios` com um administrador, cadastrar um gestor fictício e autenticar com ele. Confirmar que a opção Administração não aparece para gestor/técnico, e que URL manual retorna 403.

**Sem novas migrations/seeders**: utiliza `users` e a coluna `perfil` existentes. Testes precisam ser executados no Laragon antes de integrar o PR à `develop`.
