<?php
/** An expected API/domain failure with a safe message and HTTP status. */
class ServiceException extends RuntimeException
{
    // A domain failure carries a safe message and defaults to 400 for invalid input.
    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message, $status);
    }

    // Expose the intended HTTP code separately from the safe domain message.
    public function status(): int
    {
        return $this->getCode();
    }
}
