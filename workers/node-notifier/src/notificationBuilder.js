/**
 * Translates a Debezium CDC event from `tickets` or `ticket_comments`
 * into a structured notification record (or null when no notification applies).
 */
export function buildNotification(payload, topic, notifyOnSnapshot = false) {
  const op = payload?.op;
  const table = payload?.source?.table ?? topic.split('.').pop();
  const before = payload?.before ?? null;
  const after = payload?.after ?? null;

  if (op === 'r' && !notifyOnSnapshot) {
    return null;
  }

  if (table === 'tickets') {
    return buildTicketNotification(op, before, after);
  }

  if (table === 'ticket_comments') {
    return buildCommentNotification(op, before, after);
  }

  return null;
}

function buildTicketNotification(op, before, after) {
  if (op === 'c' || op === 'r') {
    if (!after) return null;
    return {
      eventType: 'ticket.created',
      ticketId: after.id,
      recipientUserId: after.assignee_id ?? after.requester_id ?? null,
      channel: 'in_app',
      title: `Novo chamado ${after.code}: ${after.title}`,
      message: `Chamado ${after.code} aberto com prioridade "${after.priority}" e categoria "${after.category}".`,
      payload: {
        op,
        ticket_code: after.code,
        status: after.status,
        priority: after.priority,
        category: after.category,
        requester_id: after.requester_id,
        assignee_id: after.assignee_id,
      },
    };
  }

  if (op === 'u') {
    if (!after) return null;

    if (before && before.deleted_at === null && after.deleted_at !== null) {
      return {
        eventType: 'ticket.deleted',
        ticketId: after.id,
        recipientUserId: after.requester_id ?? null,
        channel: 'in_app',
        title: `Chamado ${after.code} arquivado`,
        message: `O chamado "${after.title}" foi removido (soft delete).`,
        payload: { op, ticket_code: after.code, deleted_at: after.deleted_at },
      };
    }

    if (before && before.status !== after.status) {
      return {
        eventType: 'ticket.status_changed',
        ticketId: after.id,
        recipientUserId: after.requester_id ?? after.assignee_id ?? null,
        channel: 'in_app',
        title: `Status do chamado ${after.code} alterado`,
        message: `Status alterado de "${before.status}" para "${after.status}".`,
        payload: {
          op,
          ticket_code: after.code,
          previous_status: before.status,
          new_status: after.status,
        },
      };
    }

    if (before && before.assignee_id !== after.assignee_id) {
      return {
        eventType: 'ticket.assigned',
        ticketId: after.id,
        recipientUserId: after.assignee_id ?? after.requester_id ?? null,
        channel: 'in_app',
        title: `Responsável do chamado ${after.code} atualizado`,
        message: after.assignee_id
          ? `Chamado atribuído ao agente #${after.assignee_id}.`
          : 'Chamado desatribuído.',
        payload: {
          op,
          ticket_code: after.code,
          previous_assignee_id: before.assignee_id,
          new_assignee_id: after.assignee_id,
        },
      };
    }

    if (before && before.priority !== after.priority) {
      return {
        eventType: 'ticket.priority_changed',
        ticketId: after.id,
        recipientUserId: after.assignee_id ?? after.requester_id ?? null,
        channel: 'in_app',
        title: `Prioridade do chamado ${after.code} alterada`,
        message: `Prioridade alterada de "${before.priority}" para "${after.priority}".`,
        payload: {
          op,
          ticket_code: after.code,
          previous_priority: before.priority,
          new_priority: after.priority,
        },
      };
    }

    return {
      eventType: 'ticket.updated',
      ticketId: after.id,
      recipientUserId: after.assignee_id ?? after.requester_id ?? null,
      channel: 'in_app',
      title: `Chamado ${after.code} atualizado`,
      message: `Os detalhes do chamado "${after.title}" foram atualizados.`,
      payload: {
        op,
        ticket_code: after.code,
        status: after.status,
        priority: after.priority,
      },
    };
  }

  if (op === 'd') {
    if (!before) return null;
    return {
      eventType: 'ticket.deleted',
      ticketId: before.id,
      recipientUserId: before.requester_id ?? null,
      channel: 'in_app',
      title: `Chamado ${before.code} excluído`,
      message: `O chamado "${before.title}" foi removido definitivamente.`,
      payload: { op, ticket_code: before.code },
    };
  }

  return null;
}

function buildCommentNotification(op, before, after) {
  if (op === 'c' || op === 'r') {
    if (!after) return null;
    const isInternal = Boolean(after.is_internal);
    const preview = String(after.body ?? '').slice(0, 140);
    return {
      eventType: isInternal ? 'ticket.internal_note_added' : 'ticket.comment_added',
      ticketId: after.ticket_id,
      recipientUserId: after.author_id ?? null,
      channel: isInternal ? 'internal_note' : 'in_app',
      title: isInternal
        ? `Nova nota interna no chamado #${after.ticket_id}`
        : `Novo comentário no chamado #${after.ticket_id}`,
      message: preview,
      payload: {
        op,
        comment_id: after.id,
        ticket_id: after.ticket_id,
        author_id: after.author_id,
        is_internal: isInternal,
      },
    };
  }

  if (op === 'u') {
    if (!after) return null;
    return {
      eventType: 'ticket.comment_updated',
      ticketId: after.ticket_id,
      recipientUserId: after.author_id ?? null,
      channel: after.is_internal ? 'internal_note' : 'in_app',
      title: `Comentário #${after.id} editado no chamado #${after.ticket_id}`,
      message: String(after.body ?? '').slice(0, 140),
      payload: {
        op,
        comment_id: after.id,
        ticket_id: after.ticket_id,
        author_id: after.author_id,
      },
    };
  }

  if (op === 'd') {
    if (!before) return null;
    return {
      eventType: 'ticket.comment_deleted',
      ticketId: before.ticket_id,
      recipientUserId: before.author_id ?? null,
      channel: before.is_internal ? 'internal_note' : 'in_app',
      title: `Comentário #${before.id} removido do chamado #${before.ticket_id}`,
      message: 'Um comentário foi excluído do chamado.',
      payload: {
        op,
        comment_id: before.id,
        ticket_id: before.ticket_id,
      },
    };
  }

  return null;
}
