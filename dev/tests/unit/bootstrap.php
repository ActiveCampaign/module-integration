<?php
/**
 * PHPUnit bootstrap for running the modules' Test/Unit suites from this repository alone.
 *
 * If a Composer autoloader with the real Magento framework is available, it is used. Otherwise each
 * Magento, Guzzle and PSR type the tests touch is declared here as a minimal stand-in, and only when
 * the real one cannot be loaded. Not used by Magento at runtime: it sits outside every module directory.
 */

namespace {
    $root = dirname(__DIR__, 3);
    if (is_file($root . '/vendor/autoload.php')) {
        require $root . '/vendor/autoload.php';
    }

    spl_autoload_register(function ($class) use ($root) {
        if (strpos($class, 'ActiveCampaign\\') !== 0) {
            return;
        }
        $file = $root . '/' . str_replace('\\', '/', substr($class, strlen('ActiveCampaign\\'))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    });

    if (!function_exists('__')) {
        function __($text)
        {
            return $text;
        }
    }
}

namespace Magento\Framework {
    if (!class_exists(Phrase::class)) {
        class Phrase
        {
        }
    }
    if (!class_exists(DataObject::class)) {
        class DataObject
        {
            protected $_data = [];

            public function getData($key = '', $index = null)
            {
                return $key === '' ? $this->_data : ($this->_data[$key] ?? null);
            }

            public function setData($key, $value = null)
            {
                if (is_array($key)) {
                    $this->_data = $key;
                } else {
                    $this->_data[$key] = $value;
                }
                return $this;
            }

            public function unsetData($key = null)
            {
                if ($key === null) {
                    $this->_data = [];
                } else {
                    unset($this->_data[$key]);
                }
                return $this;
            }

            public function __call($method, $args)
            {
                $key = strtolower(trim(preg_replace('/([A-Z]|[0-9]+)/', '_$1', substr($method, 3)), '_'));
                switch (substr($method, 0, 3)) {
                    case 'get':
                        return $this->getData($key);
                    case 'set':
                        return $this->setData($key, $args[0] ?? null);
                    case 'uns':
                        return $this->unsetData($key);
                }
                throw new \BadMethodCallException($method);
            }
        }
    }
}

namespace Magento\Framework\DataObject {
    if (!interface_exists(IdentityInterface::class)) {
        interface IdentityInterface
        {
            public function getIdentities();
        }
    }
}

namespace Magento\Framework\Model {
    if (!class_exists(AbstractModel::class)) {
        class AbstractModel extends \Magento\Framework\DataObject
        {
            public function save()
            {
                return $this;
            }
        }
    }
}

namespace Magento\Framework\App\Helper {
    if (!class_exists(Context::class)) {
        class Context
        {
        }
    }
    if (!class_exists(AbstractHelper::class)) {
        abstract class AbstractHelper
        {
            public function __construct(Context $context)
            {
            }
        }
    }
}

namespace Magento\Framework\App\Config {
    if (!class_exists(Value::class)) {
        class Value extends \Magento\Framework\DataObject
        {
        }
    }
}

namespace Magento\Framework\Serialize\Serializer {
    if (!class_exists(Json::class)) {
        class Json
        {
            public function serialize($data)
            {
                return json_encode($data);
            }

            public function unserialize($string)
            {
                return json_decode($string, true);
            }
        }
    }
}

namespace Magento\Framework\Logger {
    if (!class_exists(Monolog::class)) {
        class Monolog
        {
            public function info($message, array $context = [])
            {
            }

            public function critical($message, array $context = [])
            {
            }
        }
    }
}

namespace Magento\Framework\DB {
    if (!class_exists(Select::class)) {
        class Select
        {
            public function from($name, $cols = '*', $schema = null)
            {
                return $this;
            }

            public function where($cond, $value = null, $type = null)
            {
                return $this;
            }

            public function order($spec)
            {
                return $this;
            }

            public function limit($count = null, $offset = null)
            {
                return $this;
            }
        }
    }
}

namespace Magento\Framework\DB\Adapter {
    if (!interface_exists(AdapterInterface::class)) {
        interface AdapterInterface
        {
            public function isTableExists($tableName, $schemaName = null);

            public function select();

            public function fetchPairs($sql, $bind = []);

            public function update($table, array $bind, $where = '');

            public function beginTransaction();

            public function commit();

            public function rollBack();
        }
    }
}

namespace Magento\Framework\Setup {
    if (!interface_exists(ModuleDataSetupInterface::class)) {
        interface ModuleDataSetupInterface
        {
            public function getConnection();

            public function getTable($tableName);
        }
    }
}

namespace Magento\Framework\Setup\Patch {
    if (!interface_exists(PatchInterface::class)) {
        interface PatchInterface
        {
            public static function getDependencies();

            public function getAliases();
        }
    }
    if (!interface_exists(DataPatchInterface::class)) {
        interface DataPatchInterface extends PatchInterface
        {
            public function apply();
        }
    }
    if (!interface_exists(NonTransactionableInterface::class)) {
        interface NonTransactionableInterface
        {
        }
    }
}

namespace Psr\Http\Message {
    if (!interface_exists(StreamInterface::class)) {
        interface StreamInterface
        {
            public function getContents();
        }
    }
    if (!interface_exists(ResponseInterface::class)) {
        interface ResponseInterface
        {
            public function getBody();

            public function getStatusCode();
        }
    }
}

namespace GuzzleHttp {
    if (!class_exists(RequestOptions::class)) {
        class RequestOptions
        {
            const HEADERS = 'headers';
            const BODY = 'body';
        }
    }
    if (!interface_exists(ClientInterface::class)) {
        interface ClientInterface
        {
            public function request($method, $uri, array $options = []);
        }
    }
    if (!class_exists(Client::class)) {
        class Client implements ClientInterface
        {
            public function request($method, $uri, array $options = [])
            {
                throw new \LogicException('Stand-in client: inject a mock');
            }
        }
    }
}

namespace GuzzleHttp\Exception {
    if (!interface_exists(GuzzleException::class)) {
        interface GuzzleException
        {
        }
    }
}
