<?php
declare(strict_types=1);

namespace Smf\Sdk\Contracts;

interface ResponseInterface extends \JsonSerializable
{
    /** @return array{success:bool,status_code:int,data:mixed,error:?string,raw:string} */
    public function jsonSerialize(): array;
}
