<?php

declare (strict_types=1);
namespace Rector\NodeTypeResolver\Node;

use PHPStan\Analyser\Scope;
/**
 * @enum
 */
final class AttributeKey
{
    /**
     * Internal php-parser key for String_, Int_ and Float_ nodes to hold original value (with "_" separators etc.)
     * @var string
     */
    public const RAW_VALUE = 'rawValue';
    /**
     * @see Scope
     * @var string
     */
    public const SCOPE = 'scope';
    /**
     * Internal php-parser name.
     * Do not change this even if you want!
     * @var string
     */
    public const ORIGINAL_NODE = 'origNode';
    /**
     * Internal php-parser name.
     * Do not change this even if you want!
     * @var string
     */
    public const COMMENTS = 'comments';
    /**
     * Internal php-parser name.
     * Do not change this even if you want!
     * @var string
     */
    public const ORIGINAL_NAME = 'originalName';
    /**
     * Internal php-parser name.
     * Do not change this even if you want!
     * @var string
     */
    public const NAMESPACED_NAME = 'namespacedName';
    /**
     * @api
     *
     * Internal php-parser name.
     * Do not change this even if you want!
     * @var string
     */
    public const DOC_INDENTATION = 'docIndentation';
    /**
     * @var string
     * Use often in php-parser
     */
    public const KIND = 'kind';
    /**
     * @var string
     */
    public const PHP_DOC_INFO = 'php_doc_info';
    /**
     * @var string
     */
    public const IS_REGULAR_PATTERN = 'is_regular_pattern';
    /**
     * @var string
     */
    public const WRAPPED_IN_PARENTHESES = 'wrapped_in_parentheses';
    /**
     * To pass PHP 8.0 attribute FQN names
     * @var string
     */
    public const PHP_ATTRIBUTE_NAME = 'php_attribute_name';
    /**
     * @api
     *
     * Used internally by php-parser
     * @var string
     */
    public const DOC_LABEL = 'docLabel';
    /**
     * Prints array in newlined fastion, one item per line
     * @var string
     */
    public const NEWLINED_ARRAY_PRINT = 'newlined_array_print';
    /**
     * Prints params in newlined fashion, one param per line
     * @var string
     */
    public const NEWLINED_PARAMS_PRINT = 'newlined_params_print';
    /**
     * @var string
     */
    public const IS_ASSIGNED_TO = 'is_assigned_to';
    /**
     * @var string
     */
    public const IS_GLOBAL_VAR = 'is_global_var';
    /**
     * @var string
     */
    public const IS_STATIC_VAR = 'is_static_var';
    /**
     * @var string
     */
    public const IS_BYREF_VAR = 'is_byref_var';
    /**
     * The variable was passed before to a call by a dynamic name, that can accept it by reference
     * @var string
     */
    public const IS_DYNAMIC_CALL_ARG_VAR = 'is_dynamic_call_arg_var';
    /**
     * @var string
     */
    public const IS_BEING_ASSIGNED = 'is_being_assigned';
    /**
     * @var string
     */
    public const IS_ASSIGN_OP_VAR = 'is_assign_op_var';
    /**
     * @var string
     */
    public const IS_ASSIGN_REF_EXPR = 'is_assign_ref_expr';
    /**
     * @var string
     */
    public const IS_MULTI_ASSIGN = 'is_multi_assign';
    /**
     * The assigned variable used in its own compared value, e.g. the 2nd $value in $value = $value !== false
     * @var string
     */
    public const IS_ASSIGN_VAR_IN_COMPARISON = 'is_assign_var_in_comparison';
    /**
     * @var string
     */
    public const IS_IN_LOOP_OR_SWITCH = 'is_in_loop';
    /**
     * @var string
     */
    public const IS_VARIABLE_LOOP = 'is_variable_loop';
    /**
     * Names of variables assigned anywhere in the outermost loop the if is in
     * @var string
     */
    public const LOOP_ASSIGNED_VARIABLE_NAMES = 'loop_assigned_variable_names';
    /**
     * The if shares its variables with an included file, that can change them
     * @var string
     */
    public const IS_IN_SCOPE_WITH_INCLUDE = 'is_in_scope_with_include';
    /**
     * Variable assigns above the if in their order, with true for those in a branch that might not be run
     * @var string
     */
    public const ASSIGNS_ABOVE_IF = 'assigns_above_if';
    /**
     * @var string
     */
    public const IS_IN_IF = 'is_in_if';
    /**
     * @var string
     */
    public const IS_UNSET_VAR = 'is_unset_var';
    /**
     * @var string
     */
    public const IS_ISSET_VAR = 'is_isset_var';
    /**
     * @var string
     */
    public const IS_ARRAY_IN_ATTRIBUTE = 'is_array_in_attribute';
    /**
     * @var string
     */
    public const IS_CLOSURE_IN_ATTRIBUTE = 'is_closure_in_attribute';
    /**
     * PHP 8.5 allows closures in constant expressions, but not arrow functions
     * @var string
     */
    public const IS_CLOSURE_IN_CONST_EXPR = 'is_closure_in_const_expr';
    /**
     * @var string
     */
    public const IS_STATICCALL_CLASS_NAME = 'is_staticcall_class_name';
    /**
     * @var string
     */
    public const IS_FUNCCALL_NAME = 'is_funccall_name';
    /**
     * @var string
     */
    public const IS_CONSTFETCH_NAME = 'is_constfetch_name';
    /**
     * @var string
     */
    public const IS_NEW_INSTANCE_NAME = 'is_new_instance_name';
    /**
     * @var string
     */
    public const IS_ARG_VALUE = 'is_arg_value';
    /**
     * @var string
     */
    public const IS_UNPACKED_ARG_VALUE = 'is_unpacked_arg_value';
    /**
     * @var string
     */
    public const IS_PARAM_VAR = 'is_param_var';
    /**
     * @var string
     */
    public const IS_PARAM_DEFAULT = 'is_param_default';
    /**
     * @var string
     */
    public const IS_INCREMENT_OR_DECREMENT = 'is_increment_or_decrement';
    /**
     * @var string
     */
    public const IS_RIGHT_AND = 'is_right_and';
    /**
     * @var string
     */
    public const IS_CLASS_EXTENDS = 'is_class_extends';
    /**
     * @var string
     */
    public const IS_CLASS_IMPLEMENT = 'is_class_implement';
    /**
     * String in the text passed to __(), the key of its translation
     * @var string
     */
    public const IS_TRANSLATED_TEXT = 'is_translated_text';
    /**
     * @var string
     */
    public const FROM_FUNC_CALL_NAME = 'from_func_call_name';
    /**
     * @var string
     */
    public const INSIDE_ARRAY_DIM_FETCH = 'inside_array_dim_fetch';
    /**
     * @var string
     */
    public const IS_USED_AS_ARG_BY_REF_VALUE = 'is_used_as_arg_by_ref_value';
    /**
     * @var string
     */
    public const IS_FIRST_LEVEL_STATEMENT = 'first_level_stmt';
    /**
     * @var string
     */
    public const IS_DEFAULT_PROPERTY_VALUE = 'is_default_property_value';
    /**
     * @var string
     */
    public const IS_CLASS_CONST_VALUE = 'is_default_class_const_value';
    /**
     * Array callable kept as data, not converted to first class callable,
     * e.g. 'callback'/'factory' keyed array item, Definition::setFactory() argument, event handler, or with() on a mock
     * @var string
     */
    public const IS_ARRAY_AS_STRING_CALLABLE = 'is_array_as_string_callable';
    /**
     * @var string
     */
    public const IS_INSIDE_BYREF_FUNCTION_LIKE = 'is_inside_byref_function_like';
    /**
     * @var string
     */
    public const CLASS_CONST_FETCH_NAME = 'class_const_fetch_name';
    /**
     * @var string
     */
    public const PHP_VERSION_CONDITIONED = 'php_version_conditioned';
    /**
     * @var string
     */
    public const HAS_CLOSURE_WITH_VARIADIC_ARGS = 'has_closure_with_variadic_args';
    /**
     * @var string
     */
    public const IS_IN_TRY_BLOCK = 'is_in_try_block';
    /**
     * @var string
     */
    public const NEWLINE_ON_FLUENT_CALL = 'newline_on_fluent_call';
    /**
     * The arg value is passed to a parameter whose type does not accept a Closure,
     * e.g. an array callable passed to a "string|array|null" parameter
     * @var string
     */
    public const IS_ARG_NOT_ACCEPTING_CLOSURE = 'is_arg_not_accepting_closure';
    /**
     * The array is passed to a parameter that accepts only a callable, e.g. usort($items, ['SomeClass', 'sort'])
     * @var string
     */
    public const IS_ARG_FOR_CALLABLE_PARAM = 'is_arg_for_callable_param';
    /**
     * The array is returned from a function-like whose native return type does not accept a Closure,
     * e.g. a "return [$this, 'method'];" in a method returning "array"
     * @var string
     */
    public const IS_RETURN_NOT_ACCEPTING_CLOSURE = 'is_return_not_accepting_closure';
    /**
     * The array is returned from a function-like whose native return type is "callable" or "?callable"
     * @var string
     */
    public const IS_RETURN_FOR_CALLABLE_TYPE = 'is_return_for_callable_type';
    /**
     * Closure or arrow function with rebound $this, e.g. (fn () => ...)->call($object)
     * @var string
     */
    public const IS_REBOUND_CLOSURE = 'is_rebound_closure';
    /**
     * Closure or arrow function kept as a value, e.g. in an array or a ternary, its caller can pass more args than it declares
     * @var string
     */
    public const IS_CLOSURE_WITH_UNKNOWN_CALLER = 'is_closure_with_unknown_caller';
    /**
     * Arrow function passed as preg_replace_callback() callback, that must return string
     * @var string
     */
    public const IS_STRING_CALLBACK = 'is_string_callback';
    /**
     * Subject of the switch a case belongs to, to refresh the case scope with its narrowing
     * @var string
     */
    public const SWITCH_SUBJECT = 'switch_subject';
    /**
     * Expression iterated by the foreach a key variable comes from
     * @var string
     */
    public const FOREACH_KEY_ITERATED_EXPR = 'foreach_key_iterated_expr';
}
