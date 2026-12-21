<?php

namespace App\Network;

/**
 * How a router answered a CoA or Disconnect request.
 */
enum RadiusReply
{
    case Ack;
    case Nak;
    case NoAnswer;
}
