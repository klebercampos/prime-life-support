/**
 * Prime Life Science Support — bilingual i18n engine (pt-BR / en-US)
 * Persists language in localStorage + cookie.
 */
(function (global) {
  'use strict';

  var STORAGE_KEY = 'pls_lang';
  var COOKIE_NAME = 'pls_lang';
  var COOKIE_DAYS = 365;

  var dictionaries = {
    'pt-BR': {
      // Brand & nav
      'brand.name': 'Prime Life Science Corp.',
      'brand.support': 'Suporte & RMA',
      'nav.home': 'Início',
      'nav.new_ticket': 'Abrir Chamado',
      'nav.track_ticket': 'Acompanhar Chamado',
      'nav.admin': 'Painel Prime Life',
      'nav.users': 'Usuários',
      'nav.organizations': 'Organizações',
      'nav.login': 'Login',
      'nav.logout': 'Sair',
      'nav.distributor_portal': 'Portal Distribuidor',

      'org.title': 'Organizações',
      'org.subtitle': 'Distribuidores, clientes finais e a própria Prime Life Science.',
      'org.create': 'Nova organização',
      'org.edit': 'Editar organização',
      'org.name': 'Nome',
      'org.type': 'Tipo',
      'org.type.prime': 'Prime',
      'org.type.distributor': 'Distribuidor',
      'org.type.end_customer': 'Cliente final',
      'org.filter_type': 'Filtrar por tipo',
      'org.empty': 'Nenhuma organização encontrada.',
      'org.contacts': 'Contatos',
      'org.contacts_empty': 'Nenhum contato cadastrado.',
      'org.add_contact': 'Adicionar contato',
      'org.primary': 'Principal',
      'org.members': 'Usuários vinculados',
      'org.members_empty': 'Nenhum usuário vinculado.',
      'org.attach': 'Vincular usuário',
      'org.detach': 'Desvincular',
      'org.participants': 'Participantes do chamado',
      'org.participants_empty': 'Nenhum participante vinculado.',
      'org.add_participant': 'Adicionar participante',
      'org.sales_channel': 'Canal comercial',
      'org.channel.direct_prime': 'Venda direta Prime',
      'org.channel.distributor': 'Distribuidor',
      'org.channel.unknown': 'Não definido',
      'org.role.requester': 'Solicitante',
      'org.role.distributor': 'Distribuidor',
      'org.role.end_customer': 'Cliente final',
      'org.role.prime_agent': 'Equipe Prime',
      'org.role.observer': 'Observador',
      'org.success.saved': 'Organização salva.',
      'org.success.participant': 'Participantes atualizados.',
      'org.error.not_found': 'Organização não encontrada.',
      'org.error.invalid': 'Informe nome e tipo válidos.',
      'org.error.contact_invalid': 'Informe os dados do contato.',
      'org.error.member_invalid': 'Selecione um usuário válido.',
      'org.error.participant_invalid': 'Selecione organização e papel válidos.',
      'nav.language': 'Idioma',
      'lang.pt': 'Português (BR)',
      'lang.en': 'English (US)',

      'auth.login_kicker': 'Acesso restrito',
      'auth.login_title': 'Login da equipe Prime',
      'auth.login_subtitle': 'Entre com sua conta para acessar o painel e emitir RMA.',
      'auth.login_submit': 'Entrar',
      'auth.password': 'Senha',
      'auth.password_optional': 'Nova senha (opc.)',
      'auth.users_title': 'Usuários da equipe',
      'auth.users_subtitle': 'Administradores e agentes autorizados do painel Prime Life Science.',
      'auth.user_create': 'Novo usuário',
      'auth.name': 'Nome',
      'auth.role': 'Perfil',
      'auth.role_admin': 'Administrador Prime',
      'auth.role_agent': 'Equipe Prime',
      'auth.role_distributor': 'Distribuidor',
      'auth.active': 'Ativo',
      'auth.success.saved': 'Usuário salvo com sucesso.',
      'auth.error.required': 'Faça login para continuar.',
      'auth.error.forbidden': 'Você não tem permissão para esta ação.',
      'auth.error.invalid': 'E-mail ou senha inválidos.',
      'auth.error.rate_limited': 'Muitas tentativas. Aguarde e tente novamente.',
      'auth.error.session_expired': 'Sessão expirada. Faça login novamente.',
      'auth.error.user_invalid': 'Informe nome e e-mail válidos.',
      'auth.error.password_short': 'A senha deve ter no mínimo 8 caracteres.',
      'auth.error.role': 'Perfil inválido.',
      'auth.error.email_exists': 'Este e-mail já está cadastrado.',
      'auth.error.user_missing': 'Usuário não encontrado.',
      'auth.error.last_admin': 'Não é permitido desativar o último administrador.',
      'auth.error.self_deactivate': 'Você não pode desativar a própria conta.',

      // Common
      'common.save': 'Salvar',
      'common.cancel': 'Cancelar',
      'common.search': 'Buscar',
      'common.submit': 'Enviar',
      'common.print': 'Imprimir / Salvar PDF',
      'common.loading': 'Carregando...',
      'common.actions': 'Ações',
      'common.status': 'Status',
      'common.back': 'Voltar',
      'common.yes': 'Sim',
      'common.no': 'Não',
      'common.not_found': 'Página não encontrada.',
      'home.intro': 'Portal oficial de suporte ao cliente, acompanhamento de chamados e emissão de RMA.',

      // Status
      'status.Aberto': 'Aberto',
      'status.Em Análise': 'Em Análise',
      'status.Aguardando Envio RMA': 'Aguardando Envio RMA',
      'status.Concluído': 'Concluído',
      'status.Cancelado': 'Cancelado',
      'status.new_badge': 'Novo',

      // Client portal
      'client.create_title': 'Abrir Chamado de Suporte',
      'client.create_subtitle': 'Preencha seus dados, do equipamento e descreva o problema.',
      'client.track_title': 'Acompanhar Chamado',
      'client.track_subtitle': 'Informe o protocolo e o e-mail para consultar o status.',
      'client.section.customer': 'Dados do Cliente',
      'client.section.product': 'Dados do Equipamento',
      'client.section.issue': 'Descrição do Problema',
      'client.company_name': 'Instituição / Empresa',
      'client.account_number': 'Account Number',
      'client.contact_person': 'Nome do solicitante',
      'client.email': 'E-mail',
      'client.phone': 'Telefone',
      'client.address': 'Endereço',
      'client.city': 'Cidade',
      'client.state': 'Estado',
      'client.zip_code': 'CEP / Zip Code',
      'client.fax': 'Fax',
      'client.product_name': 'Nome do produto',
      'client.brand': 'Marca',
      'client.model': 'Modelo',
      'client.item_number': 'Item Number',
      'client.serial_number': 'Número de série',
      'client.purchase_date': 'Data da compra',
      'client.purchase_origin': 'Origem da compra',
      'client.origin.nikon': 'Nikon',
      'client.origin.biolab': 'Biolab',
      'client.origin.nexcope': 'Nexcope',
      'client.origin.prime': 'Prime Life Science',
      'client.origin.other': 'Outros',
      'client.issue_description': 'Descreva o problema',
      'client.attachments': 'Anexos (fotos / PDF)',
      'client.attachments_hint': 'Até 5 arquivos · máx. 5 MB cada · JPG, PNG, GIF, WEBP ou PDF',
      'client.attachments_list': 'Anexos',
      'client.protocol': 'Protocolo',
      'client.protocol_placeholder': 'PLS-2026-1001',
      'client.send_message': 'Enviar nova mensagem',
      'client.new_message': 'Mensagem',
      'client.timeline': 'Histórico do chamado',
      'client.timeline_empty': 'Nenhuma mensagem ainda.',
      'client.receipt_title': 'Chamado registrado com sucesso',
      'client.receipt_subtitle': 'Guarde o protocolo abaixo para acompanhar o status.',
      'client.mail_sent': 'E-mail de confirmação enviado.',
      'client.mail_logged': 'Confirmação registrada em log local (SMTP não configurado).',
      'client.message_sent': 'Mensagem enviada com sucesso.',
      'client.sender_client': 'Cliente',
      'client.sender_agent': 'Atendente',
      'client.error.required': 'Preencha todos os campos obrigatórios.',
      'client.error.email': 'Informe um e-mail válido.',
      'client.error.origin': 'Selecione a origem da compra.',
      'client.error.date': 'Data da compra inválida.',
      'client.error.issue_short': 'Descreva o problema com pelo menos 10 caracteres.',
      'client.error.upload': 'Falha no upload de um ou mais anexos.',
      'client.error.upload_type': 'Anexos permitidos: JPG, PNG, GIF, WEBP ou PDF.',
      'client.error.upload_size': 'Cada anexo deve ter no máximo 5 MB.',
      'client.error.upload_limit': 'Envie no máximo 5 anexos.',
      'client.error.save': 'Não foi possível salvar o chamado. Tente novamente.',
      'client.error.csrf': 'Sessão expirada. Recarregue a página e tente novamente.',
      'client.error.not_found': 'Chamado não encontrado. Verifique o protocolo e o e-mail.',
      'client.error.track_required': 'Informe protocolo e e-mail válidos.',
      'client.error.message_required': 'Digite uma mensagem com pelo menos 3 caracteres.',
      'client.error.invite_invalid': 'Convite inválido, expirado ou revogado.',
      'client.section.channel': 'Quem está abrindo o chamado',
      'client.opened_by_channel': 'Canal de abertura',
      'client.channel.end_customer': 'Cliente final',
      'client.channel.distributor': 'Distribuidor',
      'client.channel.prime': 'Equipe Prime',
      'client.invite_token': 'Token de convite (opcional)',
      'client.viewing_as': 'Visualizando como',
      'client.events': 'Eventos',
      'client.protocol_placeholder': 'PLS-XXXXXXXXXX',
      'admin.distributor_title': 'Chamados autorizados',
      'admin.distributor_subtitle': 'Somente chamados vinculados à sua organização.',
      'admin.invites': 'Convites de acesso',
      'admin.invites_empty': 'Nenhum convite emitido.',
      'admin.create_invite': 'Criar convite',
      'admin.revoke_invite': 'Revogar',
      'admin.invite_revoked': 'Revogado',
      'admin.visibility': 'Visibilidade',
      'admin.reply_distributor': 'Enviar mensagem',
      'admin.success.invite': 'Convite criado e e-mail enviado.',
      'admin.success.invite_revoked': 'Convite revogado.',
      'admin.error.invite': 'Informe um e-mail válido para o convite.',
      'visibility.PRIVATE_INTERNAL': 'Interno Prime',
      'visibility.DISTRIBUTOR': 'Distribuidor',
      'visibility.END_CUSTOMER': 'Cliente final',
      'visibility.ALL_PARTICIPANTS': 'Todos os participantes',

      // Admin
      'admin.dashboard_title': 'Painel de Atendimento',
      'admin.dashboard_subtitle': 'Gestão de tickets e alertas da equipe Prime Life Science.',
      'admin.filter_status': 'Filtrar por status',
      'admin.filter_all': 'Todos',
      'admin.search_placeholder': 'Buscar por protocolo, empresa, e-mail ou nº de série...',
      'admin.new_tickets': 'Novos tickets',
      'admin.ticket_detail': 'Detalhe do chamado',
      'admin.internal_note': 'Nota interna',
      'admin.internal_badge': 'Nota interna',
      'admin.internal_hint': 'Notas internas ficam visíveis apenas para a equipe Prime Life Science.',
      'admin.reply_client': 'Responder ao cliente',
      'admin.change_status': 'Alterar status',
      'admin.generate_rma': 'Gerar RMA',
      'admin.assigned_to': 'Atendente responsável',
      'admin.updated_at': 'Atualizado',
      'admin.open': 'Abrir',
      'admin.empty': 'Nenhum ticket encontrado.',
      'admin.success.generic': 'Atualização salva com sucesso.',
      'admin.success.status': 'Status atualizado com sucesso.',
      'admin.success.reply': 'Resposta enviada ao cliente.',
      'admin.success.note': 'Nota interna registrada.',
      'admin.error.not_found': 'Ticket não encontrado.',
      'admin.error.status': 'Status inválido.',
      'admin.error.message': 'Digite uma mensagem com pelo menos 3 caracteres.',
      'admin.error.save': 'Não foi possível salvar. Tente novamente.',

      // RMA
      'rma.title': 'Return Merchandise Authorization',
      'rma.print': 'Imprimir / Salvar PDF',
      'rma.issue': 'Emitir RMA',
      'rma.number': 'RMA Number',
      'rma.date_issued': 'Date RMA Issued',
      'rma.processed_by': 'Processed By',
      'rma.attention': 'Attention',
      'rma.item_returned': 'Item Returned',
      'rma.date_received': 'Date Received',
      'rma.reason_codes': 'Return Reason Codes',
      'rma.reason_code': 'Reason Code',
      'rma.action_required': 'Credit, Replace or Repair?',
      'rma.action.credit': 'Credit',
      'rma.action.replace': 'Replace',
      'rma.action.repair': 'Repair',
      'rma.quantity': 'Quantity',
      'rma.po_number': 'PO Number',
      'rma.description': 'Description',
      'rma.company_name': 'Company Name',
      'rma.requested_by': 'Requested By',
      'rma.ship_to': 'Endereço de envio',
      'rma.ship_to_address': 'Ship To Address',
      'rma.office_use': 'For Office Use Only',
      'rma.credit_issued': 'Credit Issued',
      'rma.credit_amount': 'Credit Amount',
      'rma.transaction_number': 'Transaction Number',
      'rma.issued_by': 'Issued By',
      'rma.comments': 'Comments',
      'rma.steps_label': 'RMA Steps',
      'rma.steps_text': '1. Fill out this form completely 2. Prepare a copy of the sales invoice(s) for defective good(s) 3. Email per above',
      'rma.contact_person': 'Contact Person',
      'rma.contact_info': 'Contact Information',
      'rma.receiving_hours': 'Receiving Hours',
      'rma.return_address_title': 'Endereço obrigatório de envio',
      'rma.preview_hint': '(prévia)',
      'rma.existing_notice': 'Já existem RMAs para este ticket:',
      'rma.linked_list': 'RMAs vinculados',
      'rma.selected': '← selecionado',
      'rma.reason.1': '1. Quantidade errada recebida',
      'rma.reason.2': '2. Mercadoria errada recebida',
      'rma.reason.3': '3. Danificado no transporte',
      'rma.reason.4': '4. Pedido duplicado',
      'rma.reason.5': '5. Produto com defeito',
      'rma.reason.6': '6. Cliente não satisfeito',
      'rma.reason.7': '7. Item incorreto pedido',
      'rma.reason.8': '8. Quantidade incorreta pedida',
      'rma.reason.9': '9. Outro',
      'rma.error.reason': 'Selecione um Reason Code válido (1 a 9).',
      'rma.error.action': 'Selecione Credit, Replace ou Repair.',
      'rma.error.date': 'Informe a data de emissão do RMA.',
      'rma.error.processed_by': 'Informe quem processou o RMA.',
      'rma.error.save': 'Não foi possível emitir o RMA. Tente novamente.',
      'rma.error.not_found': 'RMA não encontrado.',

      // Footer
      'footer.rights': 'Todos os direitos reservados.',
      'footer.support': 'Suporte',
      'footer.address': '5550 Glades Rd, Boca Raton, FL 33431, Suite 300',
    },

    'en-US': {
      'brand.name': 'Prime Life Science Corp.',
      'brand.support': 'Support & RMA',
      'nav.home': 'Home',
      'nav.new_ticket': 'Open Ticket',
      'nav.track_ticket': 'Track Ticket',
      'nav.admin': 'Prime Life Panel',
      'nav.users': 'Users',
      'nav.organizations': 'Organizations',
      'nav.login': 'Login',
      'nav.logout': 'Sign out',
      'nav.distributor_portal': 'Distributor Portal',

      'org.title': 'Organizations',
      'org.subtitle': 'Distributors, end customers, and Prime Life Science itself.',
      'org.create': 'New organization',
      'org.edit': 'Edit organization',
      'org.name': 'Name',
      'org.type': 'Type',
      'org.type.prime': 'Prime',
      'org.type.distributor': 'Distributor',
      'org.type.end_customer': 'End customer',
      'org.filter_type': 'Filter by type',
      'org.empty': 'No organizations found.',
      'org.contacts': 'Contacts',
      'org.contacts_empty': 'No contacts registered.',
      'org.add_contact': 'Add contact',
      'org.primary': 'Primary',
      'org.members': 'Linked users',
      'org.members_empty': 'No linked users.',
      'org.attach': 'Link user',
      'org.detach': 'Unlink',
      'org.participants': 'Ticket participants',
      'org.participants_empty': 'No participants linked.',
      'org.add_participant': 'Add participant',
      'org.sales_channel': 'Sales channel',
      'org.channel.direct_prime': 'Prime direct sale',
      'org.channel.distributor': 'Distributor',
      'org.channel.unknown': 'Undefined',
      'org.role.requester': 'Requester',
      'org.role.distributor': 'Distributor',
      'org.role.end_customer': 'End customer',
      'org.role.prime_agent': 'Prime staff',
      'org.role.observer': 'Observer',
      'org.success.saved': 'Organization saved.',
      'org.success.participant': 'Participants updated.',
      'org.error.not_found': 'Organization not found.',
      'org.error.invalid': 'Enter a valid name and type.',
      'org.error.contact_invalid': 'Enter contact details.',
      'org.error.member_invalid': 'Select a valid user.',
      'org.error.participant_invalid': 'Select a valid organization and role.',
      'nav.language': 'Language',
      'lang.pt': 'Português (BR)',
      'lang.en': 'English (US)',

      'auth.login_kicker': 'Restricted access',
      'auth.login_title': 'Prime team login',
      'auth.login_subtitle': 'Sign in to access the dashboard and issue RMAs.',
      'auth.login_submit': 'Sign in',
      'auth.password': 'Password',
      'auth.password_optional': 'New password (opt.)',
      'auth.users_title': 'Team users',
      'auth.users_subtitle': 'Administrators and agents authorized for the Prime Life Science panel.',
      'auth.user_create': 'New user',
      'auth.name': 'Name',
      'auth.role': 'Role',
      'auth.role_admin': 'Prime Administrator',
      'auth.role_agent': 'Prime Staff',
      'auth.role_distributor': 'Distributor',
      'auth.active': 'Active',
      'auth.success.saved': 'User saved successfully.',
      'auth.error.required': 'Please sign in to continue.',
      'auth.error.forbidden': 'You do not have permission for this action.',
      'auth.error.invalid': 'Invalid email or password.',
      'auth.error.rate_limited': 'Too many attempts. Please wait and try again.',
      'auth.error.session_expired': 'Session expired. Please sign in again.',
      'auth.error.user_invalid': 'Enter a valid name and email.',
      'auth.error.password_short': 'Password must be at least 8 characters.',
      'auth.error.role': 'Invalid role.',
      'auth.error.email_exists': 'This email is already registered.',
      'auth.error.user_missing': 'User not found.',
      'auth.error.last_admin': 'Cannot deactivate the last administrator.',
      'auth.error.self_deactivate': 'You cannot deactivate your own account.',

      'common.save': 'Save',
      'common.cancel': 'Cancel',
      'common.search': 'Search',
      'common.submit': 'Submit',
      'common.print': 'Print / Save PDF',
      'common.loading': 'Loading...',
      'common.actions': 'Actions',
      'common.status': 'Status',
      'common.back': 'Back',
      'common.yes': 'Yes',
      'common.no': 'No',
      'common.not_found': 'Page not found.',
      'home.intro': 'Official customer support portal for ticket tracking and RMA issuance.',

      'status.Aberto': 'Open',
      'status.Em Análise': 'Under Review',
      'status.Aguardando Envio RMA': 'Awaiting RMA Shipment',
      'status.Concluído': 'Completed',
      'status.Cancelado': 'Cancelled',
      'status.new_badge': 'New',

      'client.create_title': 'Open Support Ticket',
      'client.create_subtitle': 'Fill in your details, equipment info and describe the issue.',
      'client.track_title': 'Track Ticket',
      'client.track_subtitle': 'Enter your protocol and email to check the status.',
      'client.section.customer': 'Customer Information',
      'client.section.product': 'Equipment Information',
      'client.section.issue': 'Issue Description',
      'client.company_name': 'Institution / Company',
      'client.account_number': 'Account Number',
      'client.contact_person': 'Requested by',
      'client.email': 'Email',
      'client.phone': 'Phone',
      'client.address': 'Address',
      'client.city': 'City',
      'client.state': 'State',
      'client.zip_code': 'Zip Code',
      'client.fax': 'Fax',
      'client.product_name': 'Product name',
      'client.brand': 'Brand',
      'client.model': 'Model',
      'client.item_number': 'Item Number',
      'client.serial_number': 'Serial Number',
      'client.purchase_date': 'Purchase date',
      'client.purchase_origin': 'Purchase origin',
      'client.origin.nikon': 'Nikon',
      'client.origin.biolab': 'Biolab',
      'client.origin.nexcope': 'Nexcope',
      'client.origin.prime': 'Prime Life Science',
      'client.origin.other': 'Other',
      'client.issue_description': 'Describe the issue',
      'client.attachments': 'Attachments (photos / PDF)',
      'client.attachments_hint': 'Up to 5 files · max 5 MB each · JPG, PNG, GIF, WEBP or PDF',
      'client.attachments_list': 'Attachments',
      'client.protocol': 'Protocol',
      'client.protocol_placeholder': 'PLS-2026-1001',
      'client.send_message': 'Send new message',
      'client.new_message': 'Message',
      'client.timeline': 'Ticket timeline',
      'client.timeline_empty': 'No messages yet.',
      'client.receipt_title': 'Ticket registered successfully',
      'client.receipt_subtitle': 'Keep the protocol below to track the status.',
      'client.mail_sent': 'Confirmation email sent.',
      'client.mail_logged': 'Confirmation saved to local log (SMTP not configured).',
      'client.message_sent': 'Message sent successfully.',
      'client.sender_client': 'Customer',
      'client.sender_agent': 'Agent',
      'client.error.required': 'Please fill in all required fields.',
      'client.error.email': 'Please enter a valid email.',
      'client.error.origin': 'Please select the purchase origin.',
      'client.error.date': 'Invalid purchase date.',
      'client.error.issue_short': 'Describe the issue with at least 10 characters.',
      'client.error.upload': 'One or more attachments failed to upload.',
      'client.error.upload_type': 'Allowed attachments: JPG, PNG, GIF, WEBP or PDF.',
      'client.error.upload_size': 'Each attachment must be 5 MB or less.',
      'client.error.upload_limit': 'Upload a maximum of 5 attachments.',
      'client.error.save': 'Could not save the ticket. Please try again.',
      'client.error.csrf': 'Session expired. Reload the page and try again.',
      'client.error.not_found': 'Ticket not found. Check the protocol and email.',
      'client.error.track_required': 'Enter a valid protocol and email.',
      'client.error.message_required': 'Enter a message with at least 3 characters.',
      'client.error.invite_invalid': 'Invite invalid, expired, or revoked.',
      'client.section.channel': 'Who is opening the ticket',
      'client.opened_by_channel': 'Opening channel',
      'client.channel.end_customer': 'End customer',
      'client.channel.distributor': 'Distributor',
      'client.channel.prime': 'Prime staff',
      'client.invite_token': 'Invite token (optional)',
      'client.viewing_as': 'Viewing as',
      'client.events': 'Events',
      'client.protocol_placeholder': 'PLS-XXXXXXXXXX',

      'admin.dashboard_title': 'Support Dashboard',
      'admin.dashboard_subtitle': 'Ticket management and alerts for the Prime Life Science team.',
      'admin.distributor_title': 'Authorized tickets',
      'admin.distributor_subtitle': 'Only tickets linked to your organization.',
      'admin.filter_status': 'Filter by status',
      'admin.filter_all': 'All',
      'admin.search_placeholder': 'Search by protocol, company, email or serial number...',
      'admin.new_tickets': 'New tickets',
      'admin.ticket_detail': 'Ticket detail',
      'admin.internal_note': 'Internal note',
      'admin.internal_badge': 'Internal note',
      'admin.internal_hint': 'Internal notes are visible only to the Prime Life Science team.',
      'admin.reply_client': 'Reply to client',
      'admin.reply_distributor': 'Send message',
      'admin.change_status': 'Change status',
      'admin.generate_rma': 'Generate RMA',
      'admin.assigned_to': 'Assigned to',
      'admin.updated_at': 'Updated',
      'admin.open': 'Open',
      'admin.empty': 'No tickets found.',
      'admin.invites': 'Access invites',
      'admin.invites_empty': 'No invites issued.',
      'admin.create_invite': 'Create invite',
      'admin.revoke_invite': 'Revoke',
      'admin.invite_revoked': 'Revoked',
      'admin.visibility': 'Visibility',
      'admin.success.generic': 'Update saved successfully.',
      'admin.success.status': 'Status updated successfully.',
      'admin.success.reply': 'Reply sent to the client.',
      'admin.success.note': 'Internal note saved.',
      'admin.success.invite': 'Invite created and email sent.',
      'admin.success.invite_revoked': 'Invite revoked.',
      'admin.error.not_found': 'Ticket not found.',
      'admin.error.status': 'Invalid status.',
      'admin.error.message': 'Enter a message with at least 3 characters.',
      'admin.error.save': 'Could not save. Please try again.',
      'admin.error.invite': 'Enter a valid invite email.',
      'visibility.PRIVATE_INTERNAL': 'Prime internal',
      'visibility.DISTRIBUTOR': 'Distributor',
      'visibility.END_CUSTOMER': 'End customer',
      'visibility.ALL_PARTICIPANTS': 'All participants',

      'rma.title': 'Return Merchandise Authorization',
      'rma.print': 'Print / Save PDF',
      'rma.issue': 'Issue RMA',
      'rma.number': 'RMA Number',
      'rma.date_issued': 'Date RMA Issued',
      'rma.processed_by': 'Processed By',
      'rma.attention': 'Attention',
      'rma.item_returned': 'Item Returned',
      'rma.date_received': 'Date Received',
      'rma.reason_codes': 'Return Reason Codes',
      'rma.reason_code': 'Reason Code',
      'rma.action_required': 'Credit, Replace or Repair?',
      'rma.action.credit': 'Credit',
      'rma.action.replace': 'Replace',
      'rma.action.repair': 'Repair',
      'rma.quantity': 'Quantity',
      'rma.po_number': 'PO Number',
      'rma.description': 'Description',
      'rma.company_name': 'Company Name',
      'rma.requested_by': 'Requested By',
      'rma.ship_to': 'Ship-to / Return Address',
      'rma.ship_to_address': 'Ship To Address',
      'rma.office_use': 'For Office Use Only',
      'rma.credit_issued': 'Credit Issued',
      'rma.credit_amount': 'Credit Amount',
      'rma.transaction_number': 'Transaction Number',
      'rma.issued_by': 'Issued By',
      'rma.comments': 'Comments',
      'rma.steps_label': 'RMA Steps',
      'rma.steps_text': '1. Fill out this form completely 2. Prepare a copy of the sales invoice(s) for defective good(s) 3. Email per above',
      'rma.contact_person': 'Contact Person',
      'rma.contact_info': 'Contact Information',
      'rma.receiving_hours': 'Receiving Hours',
      'rma.return_address_title': 'Mandatory return shipping address',
      'rma.preview_hint': '(preview)',
      'rma.existing_notice': 'RMAs already exist for this ticket:',
      'rma.linked_list': 'Linked RMAs',
      'rma.selected': '← selected',
      'rma.reason.1': '1. Wrong quantity received',
      'rma.reason.2': '2. Wrong merchandise received',
      'rma.reason.3': '3. Damaged in shipping',
      'rma.reason.4': '4. Duplicate order',
      'rma.reason.5': '5. Product defective',
      'rma.reason.6': '6. Customer not satisfied',
      'rma.reason.7': '7. Incorrect item ordered',
      'rma.reason.8': '8. Incorrect quantity ordered',
      'rma.reason.9': '9. Other',
      'rma.error.reason': 'Select a valid Reason Code (1 to 9).',
      'rma.error.action': 'Select Credit, Replace or Repair.',
      'rma.error.date': 'Enter the RMA issue date.',
      'rma.error.processed_by': 'Enter who processed the RMA.',
      'rma.error.save': 'Could not issue the RMA. Please try again.',
      'rma.error.not_found': 'RMA not found.',

      'footer.rights': 'All rights reserved.',
      'footer.support': 'Support',
      'footer.address': '5550 Glades Rd, Boca Raton, FL 33431, Suite 300',
    },
  };

  function setCookie(name, value, days) {
    var expires = '';
    if (days) {
      var date = new Date();
      date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
      expires = '; expires=' + date.toUTCString();
    }
    document.cookie = name + '=' + encodeURIComponent(value) + expires + '; path=/; SameSite=Lax';
  }

  function getCookie(name) {
    var match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : null;
  }

  function detectLanguage() {
    var stored = null;
    try {
      stored = localStorage.getItem(STORAGE_KEY);
    } catch (e) {
      stored = null;
    }
    var cookieLang = getCookie(COOKIE_NAME);
    var lang = stored || cookieLang || 'pt-BR';
    return dictionaries[lang] ? lang : 'pt-BR';
  }

  function t(key, lang) {
    var current = lang || I18n.lang;
    var dict = dictionaries[current] || dictionaries['pt-BR'];
    return dict[key] !== undefined ? dict[key] : key;
  }

  function applyTranslations(root) {
    var scope = root || document;
    var nodes = scope.querySelectorAll('[data-i18n]');
    nodes.forEach(function (el) {
      var key = el.getAttribute('data-i18n');
      if (!key) return;
      var value = t(key);
      if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
        var attr = el.getAttribute('data-i18n-attr') || 'placeholder';
        el.setAttribute(attr, value);
      } else {
        el.textContent = value;
      }
    });

    var htmlAttrNodes = scope.querySelectorAll('[data-i18n-html]');
    htmlAttrNodes.forEach(function (el) {
      var key = el.getAttribute('data-i18n-html');
      if (key) el.innerHTML = t(key);
    });

    document.documentElement.setAttribute('lang', I18n.lang === 'pt-BR' ? 'pt-BR' : 'en');
    updateLanguageSwitcher();
  }

  function updateLanguageSwitcher() {
    var buttons = document.querySelectorAll('[data-set-lang]');
    buttons.forEach(function (btn) {
      var lang = btn.getAttribute('data-set-lang');
      var active = lang === I18n.lang;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }

  function setLanguage(lang) {
    if (!dictionaries[lang]) {
      lang = 'pt-BR';
    }
    I18n.lang = lang;
    try {
      localStorage.setItem(STORAGE_KEY, lang);
    } catch (e) {
      /* ignore quota / private mode */
    }
    setCookie(COOKIE_NAME, lang, COOKIE_DAYS);
    applyTranslations(document);
    document.dispatchEvent(new CustomEvent('pls:languagechange', { detail: { lang: lang } }));
  }

  var I18n = {
    lang: detectLanguage(),
    dictionaries: dictionaries,
    t: t,
    setLanguage: setLanguage,
    apply: applyTranslations,
  };

  global.I18n = I18n;

  document.addEventListener('DOMContentLoaded', function () {
    applyTranslations(document);

    document.querySelectorAll('[data-set-lang]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        setLanguage(btn.getAttribute('data-set-lang'));
      });
    });
  });
})(window);
