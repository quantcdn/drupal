<?php

namespace Drupal\quant\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a Quant metadata plugin attribute.
 *
 * @see \Drupal\quant\Plugin\MetadataInterface
 * @see \Drupal\quant\Plugin\QuantMetadataManager
 * @see plugin_api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class Metadata extends Plugin {

  /**
   * Constructs a Metadata attribute.
   *
   * @param string $id
   *   The metadata ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   The metadata label.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   The plugin description.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly ?TranslatableMarkup $label = NULL,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly ?string $deriver = NULL,
  ) {}

}
