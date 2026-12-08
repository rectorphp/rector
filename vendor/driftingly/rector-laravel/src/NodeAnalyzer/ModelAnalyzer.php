<?php

namespace RectorLaravel\NodeAnalyzer;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use RectorLaravel\Tests\NodeAnalyzer\ModelAnalyzerTest;
use ReflectionException;
use Throwable;
/**
 * @see ModelAnalyzerTest
 */
final class ModelAnalyzer
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }
    /**
     * Returns the table name of a model
     *
     * @param  class-string<Model>|ObjectType  $model
     *
     * @throws InvalidArgumentException|ReflectionException
     */
    public function getTable($model): ?string
    {
        if (!is_string($model)) {
            /** @var class-string<Model> $model */
            $model = $model->getClassName();
        }
        $table = ($nullsafeVariable1 = $this->resolveModelClassToInstance($model)) ? $nullsafeVariable1->getTable() : null;
        if (!is_string($table)) {
            return null;
        }
        return $table;
    }
    /**
     * The framework sorts the segments the table is made of, so it is resolved from whichever of the two models can
     * be instantiated, as one of them can be a class which is only being analysed rather than autoloaded.
     *
     * @param  class-string<Model>|ObjectType  $model
     * @param  class-string<Model>|ObjectType  $related
     */
    public function getJoiningTable($model, $related): ?string
    {
        $modelInstance = $this->tryResolveModelClassToInstance($model);
        $relatedInstance = $this->tryResolveModelClassToInstance($related);
        $table = (($nullsafeVariable2 = $modelInstance) ? $nullsafeVariable2->joiningTable($this->resolveClassName($related), $relatedInstance) : null) ?? (($nullsafeVariable3 = $relatedInstance) ? $nullsafeVariable3->joiningTable($this->resolveClassName($model), $modelInstance) : null);
        if (!is_string($table)) {
            return null;
        }
        return $table;
    }
    /**
     * Returns the primary key for a model
     *
     * @param  class-string<Model>|ObjectType  $model
     *
     * @throws ReflectionException
     */
    public function getPrimaryKey($model): ?string
    {
        $keyName = ($nullsafeVariable4 = $this->resolveModelClassToInstance($model)) ? $nullsafeVariable4->getKeyName() : null;
        if (!is_string($keyName)) {
            return null;
        }
        return $keyName;
    }
    /**
     * Whether removing the model's own declaration of the given method would make
     * Illuminate\Database\Eloquent\Model's implementation run, rather than an
     * override from a trait used by the model or from a parent class.
     */
    public function isInheritedFromBaseModel(ClassReflection $classReflection, string $methodName): bool
    {
        foreach ($classReflection->getTraits() as $traitReflection) {
            if ($traitReflection->hasNativeMethod($methodName)) {
                return \false;
            }
        }
        $parentClassReflection = $classReflection->getParentClass();
        if (!$parentClassReflection instanceof ClassReflection) {
            return \false;
        }
        if (!$parentClassReflection->hasNativeMethod($methodName)) {
            return \true;
        }
        return $parentClassReflection->getNativeMethod($methodName)->getDeclaringClass()->getName() === 'Illuminate\Database\Eloquent\Model';
    }
    /**
     * Get the ClassReflectionFor the Model
     *
     * @param  class-string<Model>  $class
     *
     * @throws InvalidArgumentException
     */
    private function getClass(string $class): ClassReflection
    {
        if (!$this->reflectionProvider->hasClass($class)) {
            throw new InvalidArgumentException('Class not found');
        }
        $classReflection = $this->reflectionProvider->getClass($class);
        if (!$classReflection->isClass()) {
            throw new InvalidArgumentException('Class string does not resolve to class');
        }
        if (!$classReflection->isSubclassOfClass($this->reflectionProvider->getClass(Model::class))) {
            throw new InvalidArgumentException('Class is not subclass of Model');
        }
        return $classReflection;
    }
    /**
     * The model is resolved from the analysed code, so it can be a class which is unknown or not a model at all.
     *
     * @param  class-string<Model>|ObjectType  $model
     */
    private function tryResolveModelClassToInstance($model): ?Model
    {
        try {
            return $this->resolveModelClassToInstance($model);
        } catch (Throwable $exception) {
            return null;
        }
    }
    /**
     * @param  class-string<Model>|ObjectType  $model
     * @return class-string<Model>
     */
    private function resolveClassName($model): string
    {
        if (is_string($model)) {
            return $model;
        }
        /** @var class-string<Model> $className */
        $className = $model->getClassName();
        return $className;
    }
    /**
     * Create an instance of the Model to interact with
     *
     * @param  class-string<Model>|ObjectType  $model
     *
     * @throws ReflectionException
     */
    private function resolveModelClassToInstance($model): ?Model
    {
        $classReflection = is_string($model) ? $this->getClass($model) : $model->getObjectClassReflections()[0] ?? null;
        if (!$classReflection instanceof ClassReflection || $classReflection->isAbstract()) {
            return null;
        }
        if (!$classReflection->is(Model::class)) {
            return null;
        }
        try {
            /** @var Model $instance */
            $instance = $classReflection->getNativeReflection()->newInstance();
            return $instance;
        } catch (Throwable $exception) {
        }
        try {
            /** @var Model $instance */
            $instance = $classReflection->getNativeReflection()->newInstanceWithoutConstructor();
        } catch (Throwable $exception) {
            // a class which is only being analysed cannot be loaded, so no instance can be made of it
            return null;
        }
        // the class attributes are applied by the constructor, so they are applied manually when it cannot run
        if ($classReflection->hasNativeMethod('initializeModelAttributes')) {
            try {
                $instance->initializeModelAttributes();
            } catch (Throwable $exception) {
            }
        }
        return $instance;
    }
}
