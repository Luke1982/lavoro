<?php

namespace App\Domain\Tools;

/**
 * A tool about the files sent along in this conversation, offered only when
 * there are any.
 *
 * Asked "wat staat er op de offerte" in a conversation without a file, the
 * model reached for read_file, found nothing and asked for an upload, while
 * the one offerte was in Lavoro all along. Its description already said to
 * look records up; leaving the tool out is what made it look.
 */
interface ReadsConversationFiles {}
